<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Conversation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

// Workflow: cursor pagination (inbox + chat history walk with no repeats or
// gaps, internal notes stay hidden on every page), customer update cannot
// smuggle an unassign, admin stats aggregates stay correct.
class SupportDeskCursorPaginationTest extends TestCase
{
    use RefreshDatabase;

    private function user(UserRole $role, string $email): User
    {
        return User::create(['name' => $email, 'email' => $email, 'password' => 'password', 'role' => $role]);
    }

    public function test_conversation_cursor_walks_every_row_once_in_order(): void
    {
        $customer = $this->user(UserRole::Customer, 'c@test.dev');
        $ids = [];
        for ($i = 1; $i <= 5; $i++) {
            $ids[] = Conversation::create([
                'customer_id' => $customer->id, 'subject' => "Ticket {$i}",
                'last_message_at' => now()->subMinutes(10 - $i),
            ])->id;
        }
        Sanctum::actingAs($customer);

        $seen = [];
        $cursor = null;
        do {
            $page = $this->getJson('/api/conversations?per_page=2'.($cursor ? '&cursor='.urlencode($cursor) : ''))
                ->assertOk()->json('data');
            $seen = [...$seen, ...array_column($page['data'], 'id')];
            $cursor = $page['next_cursor'];
        } while ($cursor !== null);

        // Newest last_message_at first, every ticket exactly once.
        $this->assertSame(array_reverse($ids), $seen);
        $this->getJson('/api/conversations?cursor=not-a-cursor')->assertUnprocessable();
    }

    public function test_message_cursor_walks_history_and_hides_internal_notes(): void
    {
        $customer = $this->user(UserRole::Customer, 'c2@test.dev');
        $agent = $this->user(UserRole::Agent, 'a@test.dev');
        $conversation = Conversation::create(['customer_id' => $customer->id, 'subject' => 'Help']);
        foreach (range(1, 5) as $i) {
            $conversation->messages()->create(['sender_id' => $customer->id, 'body' => "msg {$i}"]);
        }
        $conversation->messages()->create(['sender_id' => $agent->id, 'body' => 'secret', 'is_internal_note' => true]);

        Sanctum::actingAs($customer);
        // Detail embeds only the latest page (config page size) + cursor.
        config(['support.pagination.messages_per_page' => 2]);
        $detail = $this->getJson("/api/conversations/{$conversation->id}")->assertOk()->json('data');
        $this->assertSame(['msg 4', 'msg 5'], array_column($detail['messages'], 'body'));
        $this->assertNotNull($detail['messages_next_cursor']);

        $bodies = array_column($detail['messages'], 'body');
        $cursor = $detail['messages_next_cursor'];
        while ($cursor !== null) {
            $page = $this->getJson("/api/conversations/{$conversation->id}/messages?per_page=2&cursor=".urlencode($cursor))
                ->assertOk()->json('data');
            $bodies = [...array_column($page['data'], 'body'), ...$bodies];
            $cursor = $page['next_cursor'];
        }
        // Full history in order; the internal note never appears for customer.
        $this->assertSame(['msg 1', 'msg 2', 'msg 3', 'msg 4', 'msg 5'], $bodies);

        // Another customer cannot page someone else's history.
        Sanctum::actingAs($this->user(UserRole::Customer, 'other@test.dev'));
        $this->getJson("/api/conversations/{$conversation->id}/messages")->assertNotFound();
    }

    public function test_customer_cannot_unassign_agent_alongside_close(): void
    {
        $customer = $this->user(UserRole::Customer, 'c3@test.dev');
        $agent = $this->user(UserRole::Agent, 'a3@test.dev');
        $conversation = Conversation::create([
            'customer_id' => $customer->id, 'assigned_agent_id' => $agent->id, 'subject' => 'Help',
        ]);

        Sanctum::actingAs($customer);
        $this->patchJson("/api/conversations/{$conversation->id}", [
            'status' => 'closed', 'assigned_agent_id' => null,
        ])->assertForbidden();
        $this->assertSame($agent->id, $conversation->fresh()->assigned_agent_id);
        $this->assertSame('open', $conversation->fresh()->status->value);
        // Plain close still works.
        $this->patchJson("/api/conversations/{$conversation->id}", ['status' => 'closed'])->assertOk();
    }

    public function test_stats_aggregates(): void
    {
        $customer = $this->user(UserRole::Customer, 'c4@test.dev');
        $agent = $this->user(UserRole::Agent, 'a4@test.dev');
        // Urgent, unassigned, created 3h ago, no first response: breached (1h SLA).
        $breached = Conversation::create(['customer_id' => $customer->id, 'subject' => 'Urgent', 'priority' => 'urgent']);
        $breached->forceFill(['created_at' => now()->subHours(3)])->save();
        // Answered in 60 minutes, assigned, resolution deadline in future.
        $answered = Conversation::create([
            'customer_id' => $customer->id, 'assigned_agent_id' => $agent->id, 'subject' => 'Done-ish',
            'status' => 'pending', 'sla_due_at' => now()->addDay(),
        ]);
        $answered->forceFill(['created_at' => now()->subHours(2), 'first_response_at' => now()->subHour()])->save();

        Sanctum::actingAs($agent);
        $stats = $this->getJson('/api/admin/stats')->assertOk()->json('data');
        $this->assertSame(1, $stats['unassigned']);
        $this->assertSame(1, $stats['sla_breached']);
        $this->assertSame(60, $stats['avg_first_response_minutes']);
    }
}
