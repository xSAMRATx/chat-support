<?php
namespace App\Http\Controllers\Api;
use App\Enums\ConversationStatus;
use App\Enums\Priority;
use App\Enums\UserRole;
use App\Models\Conversation;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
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
        // Aggregates in SQL: stats poll every few seconds, so loading every
        // responded/active row into PHP would grow with the whole ticket table.
        $avgFirstResponseMinutes = $this->avgFirstResponseMinutes();
        $active = Conversation::whereIn('status', [ConversationStatus::Open->value, ConversationStatus::Pending->value]);
        $unassigned = (clone $active)->whereNull('assigned_agent_id')->count();
        $slaBreached = (clone $active)->where(function ($q) {
            // Mirrors Conversation::isSlaBreached(): first-response deadline
            // (per priority, from config) until answered, then resolution.
            $q->where(fn ($w) => $w->whereNotNull('first_response_at')->where('sla_due_at', '<', now()));
            foreach (Priority::cases() as $priority) {
                $q->orWhere(fn ($w) => $w->whereNull('first_response_at')
                    ->where('priority', $priority->value)
                    ->where('created_at', '<', now()->subHours($priority->slaHours()['first_response'])));
            }
        })->count();

        return $this->ok([
            'total' => Conversation::count(),
            'by_status' => collect(ConversationStatus::cases())->mapWithKeys(fn ($s) => [$s->value => (int) ($byStatus[$s->value] ?? 0)]),
            'active_by_priority' => collect(Priority::cases())->mapWithKeys(fn ($p) => [$p->value => (int) ($byPriority[$p->value] ?? 0)]),
            'unassigned' => $unassigned,
            'sla_breached' => $slaBreached,
            'resolved_today' => Conversation::whereDate('resolved_at', today())->count(),
            'avg_first_response_minutes' => $avgFirstResponseMinutes,
            'agents_online' => User::whereIn('role', [UserRole::Agent->value, UserRole::Admin->value])
                ->where('last_seen_at', '>', now()->subSeconds(config('support.presence_online_seconds')))->count(),
        ]);
    }

    private function avgFirstResponseMinutes(): ?int
    {
        // Date-diff syntax differs per driver; the value is one SQL aggregate.
        $expression = match (DB::connection()->getDriverName()) {
            'mysql', 'mariadb' => 'avg(timestampdiff(minute, created_at, first_response_at))',
            'pgsql' => 'avg(extract(epoch from (first_response_at - created_at)) / 60)',
            default => 'avg((julianday(first_response_at) - julianday(created_at)) * 1440)',
        };
        $avg = Conversation::whereNotNull('first_response_at')->selectRaw($expression.' as avg_minutes')->value('avg_minutes');

        return $avg === null ? null : (int) round((float) $avg);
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
