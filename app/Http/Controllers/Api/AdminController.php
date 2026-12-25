<?php
namespace App\Http\Controllers\Api;
use App\Enums\ConversationStatus;
use App\Enums\Priority;
use App\Enums\UserRole;
use App\Models\Conversation;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class AdminController extends ApiController
{
    public function stats(): JsonResponse
    {
        $byStatus = Conversation::selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');
        $byPriority = Conversation::selectRaw('priority, count(*) as total')
            ->whereIn('status', [ConversationStatus::Open->value, ConversationStatus::Pending->value])
            ->groupBy('priority')->pluck('total', 'priority');
        $responded = Conversation::whereNotNull('first_response_at')->get(['created_at', 'first_response_at']);
        $avgFirstResponseMinutes = $responded->isEmpty() ? null
            : (int) round($responded->avg(fn ($c) => $c->created_at->diffInMinutes($c->first_response_at)));
        $active = Conversation::whereIn('status', [ConversationStatus::Open->value, ConversationStatus::Pending->value])
            ->get(['id', 'customer_id', 'assigned_agent_id', 'status', 'priority', 'sla_due_at', 'first_response_at', 'created_at']);

        return $this->ok([
            'total' => Conversation::count(),
            'by_status' => collect(ConversationStatus::cases())->mapWithKeys(fn ($s) => [$s->value => (int) ($byStatus[$s->value] ?? 0)]),
            'active_by_priority' => collect(Priority::cases())->mapWithKeys(fn ($p) => [$p->value => (int) ($byPriority[$p->value] ?? 0)]),
            'unassigned' => $active->whereNull('assigned_agent_id')->count(),
            'sla_breached' => $active->filter(fn ($c) => $c->isSlaBreached())->count(),
            'resolved_today' => Conversation::whereDate('resolved_at', today())->count(),
            'avg_first_response_minutes' => $avgFirstResponseMinutes,
            'agents_online' => User::whereIn('role', [UserRole::Agent->value, UserRole::Admin->value])
                ->where('last_seen_at', '>', now()->subSeconds(config('support.presence_online_seconds')))->count(),
        ]);
    }

    public function storeUser(Request $request): JsonResponse
    {
        if (is_string($request->input('email'))) {
            $request->merge(['email' => strtolower(trim($request->input('email')))]);
        }
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'email', 'max:150', 'unique:users,email'],
            'password' => ['required', Password::min(8)],
            'role' => ['required', Rule::enum(UserRole::class)],
        ]);
        $user = User::create($data);

        return $this->ok($this->userData($user, true), 'User created.', 201);
    }
}
