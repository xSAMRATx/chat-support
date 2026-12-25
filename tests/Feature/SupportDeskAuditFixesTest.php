<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Events\MessageSent;
use App\Models\Conversation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

// Workflow: audit fixes — broadcast auth with Sanctum tokens, internal notes fully
// invisible to customers, claim/read-receipt semantics, email case, throttling, meta.
class SupportDeskAuditFixesTest extends TestCase
{
    use RefreshDatabase;

    private function user(UserRole $role, string $email): User
    {
        return User::create(['name' => ucfirst($role->value).' '.$email, 'email' => $email, 'password' => 'password', 'role' => $role]);
    }

    public function test_broadcast_auth_accepts_sanctum_token_and_enforces_channels(): void
    {
        config(['broadcasting.default' => 'reverb',
            'broadcasting.connections.reverb.key' => 'test-key',
            'broadcasting.connections.reverb.secret' => 'test-secret',
            'broadcasting.connections.reverb.app_id' => 'test-app']);
        // Channels register on the default broadcaster at boot; in production the
        // .env already says reverb, here we re-register after switching config.
        require base_path('routes/channels.php');
        $owner = $this->user(UserRole::Customer, 'owner@test.dev');
        $other = $this->user(UserRole::Customer, 'other@test.dev');
        $agent = $this->user(UserRole::Agent, 'agent@test.dev');
        $conversation = Conversation::create(['customer_id' => $owner->id, 'subject' => 'Help']);
        // forgetGuards: the test app reuses guard state across requests; real HTTP does not.
        $auth = function (User $u, string $channel) {
            $this->app['auth']->forgetGuards();

            return $this->withHeader('Authorization', 'Bearer '.$u->createToken('t')->plainTextToken)
                ->postJson('/broadcasting/auth', ['socket_id' => '123.456', 'channel_name' => $channel]);
        };

        // Owner and staff may listen; another customer may not (IDOR on the wire).
        $auth($owner, 'private-conversation.'.$conversation->id)->assertOk()->assertJsonStructure(['auth']);
        $auth($agent, 'private-conversation.'.$conversation->id)->assertOk();
        $auth($other, 'private-conversation.'.$conversation->id)->assertForbidden();
        // Internal-note channel and staff inbox are staff-only.
        $auth($owner, 'private-conversation.'.$conversation->id.'.staff')->assertForbidden();
        $auth($agent, 'private-conversation.'.$conversation->id.'.staff')->assertOk();
        $auth($owner, 'private-staff')->assertForbidden();
        $auth($agent, 'private-staff')->assertOk();
        // No token at all: unauthenticated, not a silent session-guard failure.
        $this->app['auth']->forgetGuards();
        $this->withHeader('Authorization', '')->postJson('/broadcasting/auth', ['socket_id' => '1.2', 'channel_name' => 'private-staff'])->assertUnauthorized();
    }

    public function test_internal_note_never_touches_customer_visible_state(): void
    {
        $customer = $this->user(UserRole::Customer, 'c@test.dev');
        $agent = $this->user(UserRole::Agent, 'a@test.dev');
        $conversation = Conversation::create(['customer_id' => $customer->id, 'subject' => 'Help', 'last_message_at' => now()->subHour()]);
        $before = $conversation->last_message_at;

        Sanctum::actingAs($agent);
        $this->postJson("/api/conversations/{$conversation->id}/messages", ['body' => 'secret note', 'is_internal_note' => true])->assertCreated();
        $this->postJson("/api/conversations/{$conversation->id}/typing", ['is_internal_note' => true])->assertOk();
        // Note does not bump the customer-visible last-message time.
        $this->assertTrue($conversation->fresh()->last_message_at->equalTo($before));
        // Note broadcast goes to the staff channel only.
        $channels = collect((new MessageSent($conversation->id, 1, true))->broadcastOn())->map(fn ($c) => $c->name);
        $this->assertSame(['private-conversation.'.$conversation->id.'.staff'], $channels->all());

        Sanctum::actingAs($customer);
        $detail = $this->getJson("/api/conversations/{$conversation->id}")->assertOk();
        $this->assertCount(0, $detail->json('data.messages'));
        $this->assertSame([], $detail->json('data.typing')); // staff note-typing hidden
        $this->assertSame(0, $detail->json('data.unread_count'));
        // Agent email is private; only the owner sees their own via /me.
        $this->assertNull($detail->json('data.customer.email'));
        $this->assertSame('c@test.dev', $this->getJson('/api/me')->json('data.email'));
    }

    public function test_claim_cannot_be_stolen_and_update_semantics(): void
    {
        $customer = $this->user(UserRole::Customer, 'c2@test.dev');
        $agent = $this->user(UserRole::Agent, 'a2@test.dev');
        $agent2 = $this->user(UserRole::Agent, 'a3@test.dev');
        $conversation = Conversation::create(['customer_id' => $customer->id, 'subject' => 'Help']);

        Sanctum::actingAs($agent);
        $this->postJson("/api/conversations/{$conversation->id}/claim")->assertOk();
        Sanctum::actingAs($agent2);
        $this->postJson("/api/conversations/{$conversation->id}/claim")->assertUnprocessable();
        // Reassign and unassign explicitly.
        $this->patchJson("/api/conversations/{$conversation->id}", ['assigned_agent_id' => $agent2->id])->assertOk()
            ->assertJsonPath('data.agent.id', $agent2->id);
        $this->patchJson("/api/conversations/{$conversation->id}", ['assigned_agent_id' => null])->assertOk()
            ->assertJsonPath('data.agent', null);
        // Empty / null-only updates are rejected, never a 500.
        $this->patchJson("/api/conversations/{$conversation->id}", [])->assertUnprocessable();
        $this->patchJson("/api/conversations/{$conversation->id}", ['status' => null])->assertUnprocessable();
        // resolved_at follows status: reopening clears it.
        $this->patchJson("/api/conversations/{$conversation->id}", ['status' => 'resolved'])->assertOk();
        $this->assertNotNull($conversation->fresh()->resolved_at);
        $this->patchJson("/api/conversations/{$conversation->id}", ['status' => 'open'])->assertOk();
        $this->assertNull($conversation->fresh()->resolved_at);
    }

    public function test_read_receipts_only_from_the_other_side(): void
    {
        $customer = $this->user(UserRole::Customer, 'c3@test.dev');
        $agent = $this->user(UserRole::Agent, 'a4@test.dev');
        $agent2 = $this->user(UserRole::Agent, 'a5@test.dev');
        $conversation = Conversation::create(['customer_id' => $customer->id, 'subject' => 'Help']);
        $agentMessage = $conversation->messages()->create(['sender_id' => $agent->id, 'body' => 'reply']);
        $conversation->messages()->create(['sender_id' => $agent->id, 'body' => 'note', 'is_internal_note' => true]);
        $customerMessage = $conversation->messages()->create(['sender_id' => $customer->id, 'body' => 'thanks']);

        // Another agent opening the ticket must not fake the customer's read receipt,
        // and staff unread counts only the customer's message (not the note/reply).
        Sanctum::actingAs($agent2);
        $this->assertSame(1, $this->getJson('/api/conversations')->json('data.data.0.unread_count'));
        $this->postJson("/api/conversations/{$conversation->id}/read")->assertOk();
        $this->assertNull($agentMessage->fresh()->read_at);
        $this->assertNotNull($customerMessage->fresh()->read_at);

        Sanctum::actingAs($customer);
        $this->postJson("/api/conversations/{$conversation->id}/read")->assertOk();
        $this->assertNotNull($agentMessage->fresh()->read_at);
    }

    public function test_email_case_duplicate_is_validation_error_and_login_is_throttled(): void
    {
        $this->postJson('/api/register', ['name' => 'A', 'email' => 'Case@Test.dev',
            'password' => 'password123', 'password_confirmation' => 'password123'])->assertCreated();
        // Same mailbox, different case: clean 422, not a unique-index 500.
        $this->postJson('/api/register', ['name' => 'B', 'email' => 'case@test.dev',
            'password' => 'password123', 'password_confirmation' => 'password123'])->assertUnprocessable();
        $this->postJson('/api/login', ['email' => 'CASE@test.dev', 'password' => 'password123'])->assertOk();

        for ($i = 0; $i < 9; $i++) { // +1 successful login above = 10 hits on the login limiter
            $this->postJson('/api/login', ['email' => 'case@test.dev', 'password' => 'wrong'])->assertUnprocessable();
        }
        $this->postJson('/api/login', ['email' => 'case@test.dev', 'password' => 'wrong'])->assertTooManyRequests();
    }

    public function test_meta_follows_config_and_filters_are_validated(): void
    {
        config(['support.categories' => ['general', 'vip']]);
        $customer = $this->user(UserRole::Customer, 'c4@test.dev');
        Sanctum::actingAs($customer);
        $this->getJson('/api/meta')->assertOk()->assertJsonPath('data.categories', ['general', 'vip']);
        $this->getJson('/api/conversations?status=bogus')->assertUnprocessable();
        // LIKE wildcards in search are literal, not match-everything.
        Conversation::create(['customer_id' => $customer->id, 'subject' => '100% broken']);
        Conversation::create(['customer_id' => $customer->id, 'subject' => 'other ticket']);
        $this->assertCount(1, $this->getJson('/api/conversations?q='.urlencode('%'))->json('data.data'));
    }

    public function test_logout_clears_presence(): void
    {
        $agent = $this->user(UserRole::Agent, 'a6@test.dev');
        $agent->update(['last_seen_at' => now()]);
        Sanctum::actingAs($agent);
        $this->postJson('/api/logout')->assertOk();
        $this->assertFalse($agent->fresh()->isOnline());
    }
}
