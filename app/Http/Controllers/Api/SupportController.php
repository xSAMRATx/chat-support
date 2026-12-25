<?php
namespace App\Http\Controllers\Api;
use App\Enums\ConversationStatus;
use App\Enums\Priority;
use App\Enums\UserRole;
use App\Events\ConversationUpdated;
use App\Events\MessageSent;
use App\Events\UserTyping;
use App\Mail\SupportMail;
use App\Models\Attachment;
use App\Models\CannedReply;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

class SupportController extends ApiController
{
    public function meta(): JsonResponse
    {
        return $this->ok([
            'categories' => config('support.categories'),
            'priorities' => array_column(Priority::cases(), 'value'),
            'statuses' => array_column(ConversationStatus::cases(), 'value'),
            'attachment_mimes' => config('support.attachment.mimes'),
            'attachment_max_kb' => config('support.attachment.max_kb'),
        ]);
    }

    public function index(Request $request): JsonResponse
    {
        $request->validate([
            'status' => ['nullable', Rule::enum(ConversationStatus::class)],
            'priority' => ['nullable', Rule::enum(Priority::class)],
            'q' => ['nullable', 'string', 'max:100'],
        ]);
        $user = $request->user();
        $query = Conversation::with(['customer', 'agent'])
            ->withCount(['messages as unread_count' => fn ($q) => $q->whereNull('read_at')
                ->when($user->isStaff(),
                    fn ($m) => $m->whereHas('sender', fn ($s) => $s->where('role', UserRole::Customer->value)),
                    fn ($m) => $m->where('sender_id', '!=', $user->id)->where('is_internal_note', false))])
            ->when(! $user->isStaff(), fn ($q) => $q->where('customer_id', $user->id))
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->string('status')))
            ->when($request->filled('priority'), fn ($q) => $q->where('priority', $request->string('priority')))
            ->when($request->boolean('mine') && $user->isStaff(), fn ($q) => $q->where('assigned_agent_id', $user->id))
            ->when($request->boolean('unassigned') && $user->isStaff(), fn ($q) => $q->whereNull('assigned_agent_id'))
            ->when($request->filled('q'), fn ($q) => $q->whereRaw("subject like ? escape '!'", ['%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $request->string('q')).'%']))
            ->orderByDesc('last_message_at')->orderByDesc('id');
        $page = $query->paginate(min(max((int) $request->input('per_page', 30), 1), 100));

        return $this->ok([
            'data' => collect($page->items())->map(fn ($c) => $this->conversationData($c, $user))->values(),
            'current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'total' => $page->total(),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'subject' => ['required', 'string', 'max:180'],
            'message' => ['required', 'string', 'max:5000'],
            'category' => ['nullable', Rule::in(config('support.categories'))],
            'priority' => ['nullable', Rule::enum(Priority::class)],
        ]);
        $priority = Priority::from($data['priority'] ?? Priority::Normal->value);
        $conversation = Conversation::create([
            'customer_id' => $request->user()->id,
            'subject' => $data['subject'],
            'category' => $data['category'] ?? config('support.categories.0'),
            'priority' => $priority,
            'status' => ConversationStatus::Open,
            'sla_due_at' => now()->addHours($priority->slaHours()['resolution']),
            'last_message_at' => now(),
        ]);
        $message = $conversation->messages()->create(['sender_id' => $request->user()->id, 'body' => $data['message']]);
        Mail::to($request->user()->email)->queue(new SupportMail(
            'Ticket received: '.$conversation->subject,
            'We received your ticket',
            'Ticket #'.$conversation->id.' ('.$conversation->subject.') is open. Our team will reply here soon.'
        ));
        broadcast(new ConversationUpdated($conversation->id, 'created'));

        return $this->ok($this->detail($conversation->fresh(['customer', 'agent']), $request->user()), 'Ticket created.', 201);
    }

    public function show(Request $request, Conversation $conversation): JsonResponse
    {
        $this->authorizeView($request, $conversation);

        return $this->ok($this->detail($conversation->load(['customer', 'agent']), $request->user()));
    }

    public function sendMessage(Request $request, Conversation $conversation): JsonResponse
    {
        $this->authorizeView($request, $conversation);
        $data = $request->validate([
            'body' => ['nullable', 'string', 'max:5000', 'required_without:attachment'],
            'is_internal_note' => ['nullable', 'boolean'],
            'attachment' => ['nullable', 'file', 'max:'.config('support.attachment.max_kb'),
                'mimes:'.implode(',', config('support.attachment.mimes'))],
        ]);
        $isNote = $request->boolean('is_internal_note');
        abort_if($isNote && ! $request->user()->isStaff(), 403, 'Only staff can add internal notes.');
        abort_if($conversation->status === ConversationStatus::Closed, 422, 'This conversation is closed.');

        $message = $conversation->messages()->create([
            'sender_id' => $request->user()->id,
            'body' => $data['body'] ?? null,
            'is_internal_note' => $isNote,
        ]);
        if ($request->hasFile('attachment')) {
            $file = $request->file('attachment');
            $path = $file->store('attachments/'.$conversation->id, 'local');
            $message->attachments()->create([
                'path' => $path, 'original_name' => $file->getClientOriginalName(),
                'mime_type' => $file->getMimeType(), 'size' => $file->getSize(),
            ]);
        }
        $updates = $isNote ? [] : ['last_message_at' => now()];
        if ($request->user()->isStaff() && ! $isNote) {
            if ($conversation->first_response_at === null) {
                $updates['first_response_at'] = now();
            }
            if ($conversation->status === ConversationStatus::Open) {
                $updates['status'] = ConversationStatus::Pending;
            }
            if ($conversation->assigned_agent_id === null) {
                $updates['assigned_agent_id'] = $request->user()->id;
            }
        }
        if (! $request->user()->isStaff() && in_array($conversation->status, [ConversationStatus::Pending, ConversationStatus::Resolved], true)) {
            $updates['status'] = ConversationStatus::Open;
            $updates['resolved_at'] = null;
        }
        $conversation->update($updates);

        if ($request->user()->isStaff() && ! $isNote && $conversation->customer) {
            Mail::to($conversation->customer->email)->queue(new SupportMail(
                'New reply: '.$conversation->subject,
                'Support replied to your ticket',
                'Ticket #'.$conversation->id.' has a new reply. Open SupportDesk to read and respond.'
            ));
        }
        broadcast(new MessageSent($conversation->id, $message->id, $isNote))->toOthers();

        return $this->ok($this->messageData($message->load(['sender', 'attachments'])), 'Message sent.', 201);
    }

    public function update(Request $request, Conversation $conversation): JsonResponse
    {
        $this->authorizeView($request, $conversation);
        $data = $request->validate([
            'status' => ['nullable', Rule::enum(ConversationStatus::class)],
            'priority' => ['nullable', Rule::enum(Priority::class)],
            'assigned_agent_id' => ['nullable', 'integer', 'exists:users,id'],
        ]);
        // Explicit null status/priority means "no change"; assigned_agent_id null means unassign.
        foreach (['status', 'priority'] as $field) {
            if (array_key_exists($field, $data) && $data[$field] === null) {
                unset($data[$field]);
            }
        }
        abort_if($data === [], 422, 'Nothing to update.');
        if (! $request->user()->isStaff()) {
            // Customers may only close/reopen their own ticket.
            abort_unless(array_keys(array_filter($data, fn ($v) => $v !== null)) === ['status']
                && in_array($data['status'] ?? null, ['closed', 'open'], true), 403, 'Forbidden.');
        }
        if (isset($data['assigned_agent_id'])) {
            $agent = User::findOrFail($data['assigned_agent_id']);
            abort_unless($agent->isStaff(), 422, 'Assignee must be an agent or admin.');
        }
        if (($data['status'] ?? null) === ConversationStatus::Resolved->value) {
            $data['resolved_at'] = now();
        } elseif (in_array($data['status'] ?? null, [ConversationStatus::Open->value, ConversationStatus::Pending->value], true)) {
            $data['resolved_at'] = null;
        }
        if (isset($data['priority'])) {
            $data['sla_due_at'] = $conversation->created_at->copy()
                ->addHours(Priority::from($data['priority'])->slaHours()['resolution']);
        }
        $conversation->update($data);
        broadcast(new ConversationUpdated($conversation->id, 'updated'))->toOthers();

        return $this->ok($this->conversationData($conversation->fresh(['customer', 'agent']), $request->user()), 'Conversation updated.');
    }

    public function claim(Request $request, Conversation $conversation): JsonResponse
    {
        abort_unless($request->user()->isStaff(), 403, 'Forbidden.');
        DB::transaction(function () use ($request, $conversation): void {
            $locked = Conversation::whereKey($conversation->id)->lockForUpdate()->firstOrFail();
            abort_if($locked->assigned_agent_id !== null && $locked->assigned_agent_id !== $request->user()->id,
                422, 'This conversation is already claimed by another agent.');
            $locked->update(['assigned_agent_id' => $request->user()->id]);
        });
        broadcast(new ConversationUpdated($conversation->id, 'claimed'))->toOthers();

        return $this->ok($this->conversationData($conversation->fresh(['customer', 'agent']), $request->user()), 'Conversation claimed.');
    }

    public function markRead(Request $request, Conversation $conversation): JsonResponse
    {
        $this->authorizeView($request, $conversation);
        $conversation->messages()->whereNull('read_at')
            ->when($request->user()->isStaff(),
                fn ($q) => $q->whereHas('sender', fn ($s) => $s->where('role', UserRole::Customer->value)),
                fn ($q) => $q->where('sender_id', '!=', $request->user()->id)->where('is_internal_note', false))
            ->update(['read_at' => now()]);
        broadcast(new ConversationUpdated($conversation->id, 'read'))->toOthers();

        return $this->ok(['read' => true]);
    }

    public function typing(Request $request, Conversation $conversation): JsonResponse
    {
        $this->authorizeView($request, $conversation);
        $isNote = $request->user()->isStaff() && $request->boolean('is_internal_note');
        $key = 'typing:'.$conversation->id;
        $typing = Cache::get($key, []);
        $typing[$request->user()->id] = ['name' => $request->user()->name, 'note' => $isNote, 'until' => now()->addSeconds(6)->timestamp];
        Cache::put($key, $typing, now()->addSeconds(10));
        broadcast(new UserTyping($conversation->id, $request->user()->id, $request->user()->name, $isNote))->toOthers();

        return $this->ok(['typing' => true]);
    }

    public function downloadAttachment(Request $request, Attachment $attachment): StreamedResponse
    {
        $message = $attachment->message()->with('conversation')->firstOrFail();
        $this->authorizeView($request, $message->conversation);
        abort_if($message->is_internal_note && ! $request->user()->isStaff(), 403, 'Forbidden.');
        abort_unless(Storage::disk('local')->exists($attachment->path), 404);

        return Storage::disk('local')->download($attachment->path, $attachment->original_name);
    }

    public function agents(): JsonResponse
    {
        $agents = User::whereIn('role', [UserRole::Agent->value, UserRole::Admin->value])
            ->withCount(['assignedConversations as open_count' => fn ($q) => $q
                ->whereIn('status', [ConversationStatus::Open->value, ConversationStatus::Pending->value])])
            ->orderBy('name')->get()
            ->map(fn ($u) => [...$this->userData($u), 'open_count' => (int) $u->open_count]);

        return $this->ok($agents);
    }

    public function cannedReplies(): JsonResponse
    {
        return $this->ok(CannedReply::orderBy('title')->get(['id', 'title', 'body', 'created_by', 'created_at']));
    }

    public function storeCannedReply(Request $request): JsonResponse
    {
        $data = $request->validate(['title' => ['required', 'string', 'max:120'], 'body' => ['required', 'string', 'max:5000']]);
        $reply = CannedReply::create([...$data, 'created_by' => $request->user()->id]);

        return $this->ok($reply, 'Canned reply saved.', 201);
    }

    public function deleteCannedReply(CannedReply $cannedReply): JsonResponse
    {
        $cannedReply->delete();

        return $this->ok(null, 'Canned reply deleted.');
    }

    private function authorizeView(Request $request, Conversation $conversation): void
    {
        abort_unless($conversation->visibleTo($request->user()), 404);
    }

    private function detail(Conversation $conversation, User $viewer): array
    {
        $messages = $conversation->messages()->with(['sender', 'attachments'])
            ->when(! $viewer->isStaff(), fn ($q) => $q->where('is_internal_note', false))
            ->get()->map(fn ($m) => $this->messageData($m))->values();
        $typing = collect(Cache::get('typing:'.$conversation->id, []))
            ->filter(fn ($t, $id) => $t['until'] > now()->timestamp && (int) $id !== $viewer->id
                && ($viewer->isStaff() || empty($t['note'])))
            ->map(fn ($t) => $t['name'])->values();

        return [...$this->conversationData($conversation, $viewer), 'messages' => $messages, 'typing' => $typing];
    }
}
