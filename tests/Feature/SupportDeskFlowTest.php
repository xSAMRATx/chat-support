<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Mail\SupportMail;
use App\Models\Conversation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

// Workflow: customer opens ticket -> agent claims/replies -> read receipts,
// internal notes stay staff-only, attachments stay private, SLA/stats follow config.
class SupportDeskFlowTest extends TestCase
{
    use RefreshDatabase;

    private function user(UserRole $role, string $email): User
    {
        return User::create(['name' => ucfirst($role->value), 'email' => $email, 'password' => 'password', 'role' => $role]);
    }

    public function test_register_creates_customer_and_login_works(): void
    {
        $this->postJson('/api/register', [
            'name' => 'New Customer', 'email' => 'new@test.dev',
            'password' => 'password123', 'password_confirmation' => 'password123',
        ])->assertCreated()->assertJsonPath('data.user.role', 'customer');

        $this->postJson('/api/login', ['email' => 'new@test.dev', 'password' => 'password123'])
            ->assertOk()->assertJsonStructure(['data' => ['user', 'token']]);
        $this->postJson('/api/login', ['email' => 'new@test.dev', 'password' => 'wrong'])
            ->assertUnprocessable();
    }

    public function test_customer_creates_ticket_with_sla_and_queued_email(): void
    {
        Mail::fake();
        $customer = $this->user(UserRole::Customer, 'c@test.dev');
        Sanctum::actingAs($customer);

        $response = $this->postJson('/api/conversations', [
            'subject' => 'App crashes', 'message' => 'It crashes on save.',
            'category' => 'technical', 'priority' => 'urgent',
        ])->assertCreated()
            ->assertJsonPath('data.status', 'open')
            ->assertJsonPath('data.messages.0.body', 'It crashes on save.');

        // Urgent SLA resolution = 4 hours from config/support.php (center of truth).
        $conversation = Conversation::findOrFail($response->json('data.id'));
        $this->assertEqualsWithDelta(now()->addHours(4)->timestamp, $conversation->sla_due_at->timestamp, 5);
        Mail::assertQueued(SupportMail::class);
    }

    public function test_customer_cannot_see_other_customers_ticket_or_internal_notes(): void
    {
        $owner = $this->user(UserRole::Customer, 'owner@test.dev');
        $other = $this->user(UserRole::Customer, 'other@test.dev');
        $agent = $this->user(UserRole::Agent, 'agent@test.dev');
        $conversation = Conversation::create(['customer_id' => $owner->id, 'subject' => 'Secret', 'last_message_at' => now()]);
        $conversation->messages()->create(['sender_id' => $owner->id, 'body' => 'hello']);
        $conversation->messages()->create(['sender_id' => $agent->id, 'body' => 'internal only', 'is_internal_note' => true]);

        Sanctum::actingAs($other);
        $this->getJson("/api/conversations/{$conversation->id}")->assertNotFound();
        $this->getJson('/api/conversations')->assertOk()->assertJsonPath('data.data', [])->assertJsonPath('data.next_cursor', null);

        Sanctum::actingAs($owner);
        $detail = $this->getJson("/api/conversations/{$conversation->id}")->assertOk();
        $this->assertCount(1, $detail->json('data.messages'));
        $this->postJson("/api/conversations/{$conversation->id}/messages", ['body' => 'note?', 'is_internal_note' => true])
            ->assertForbidden();

        Sanctum::actingAs($agent);
        $this->assertCount(2, $this->getJson("/api/conversations/{$conversation->id}")->json('data.messages'));
    }

    public function test_agent_claim_reply_read_receipts_and_status_flow(): void
    {
        Mail::fake();
        $customer = $this->user(UserRole::Customer, 'c2@test.dev');
        $agent = $this->user(UserRole::Agent, 'a2@test.dev');
        $conversation = Conversation::create(['customer_id' => $customer->id, 'subject' => 'Help', 'last_message_at' => now()]);
        $first = $conversation->messages()->create(['sender_id' => $customer->id, 'body' => 'please help']);

        Sanctum::actingAs($customer);
        $this->postJson("/api/conversations/{$conversation->id}/claim")->assertForbidden();

        Sanctum::actingAs($agent);
        $this->postJson("/api/conversations/{$conversation->id}/claim")->assertOk()
            ->assertJsonPath('data.agent.id', $agent->id);
        $this->postJson("/api/conversations/{$conversation->id}/read")->assertOk();
        $this->assertNotNull($first->fresh()->read_at);

        $this->postJson("/api/conversations/{$conversation->id}/messages", ['body' => 'On it!'])->assertCreated();
        $conversation->refresh();
        $this->assertNotNull($conversation->first_response_at);
        $this->assertSame('pending', $conversation->status->value);
        Mail::assertQueued(SupportMail::class);

        // Customer reply reopens a resolved ticket.
        $this->patchJson("/api/conversations/{$conversation->id}", ['status' => 'resolved'])->assertOk();
        Sanctum::actingAs($customer);
        $this->postJson("/api/conversations/{$conversation->id}/messages", ['body' => 'still broken'])->assertCreated();
        $this->assertSame('open', $conversation->fresh()->status->value);
        // Customer may close own ticket but not change priority.
        $this->patchJson("/api/conversations/{$conversation->id}", ['priority' => 'low'])->assertForbidden();
        $this->patchJson("/api/conversations/{$conversation->id}", ['status' => 'closed'])->assertOk();
        $this->postJson("/api/conversations/{$conversation->id}/messages", ['body' => 'hello?'])->assertUnprocessable();
    }

    public function test_attachment_is_private_and_validated(): void
    {
        Storage::fake('local');
        $customer = $this->user(UserRole::Customer, 'c3@test.dev');
        $other = $this->user(UserRole::Customer, 'o3@test.dev');
        $conversation = Conversation::create(['customer_id' => $customer->id, 'subject' => 'File', 'last_message_at' => now()]);

        Sanctum::actingAs($customer);
        $this->postJson("/api/conversations/{$conversation->id}/messages", [
            'attachment' => UploadedFile::fake()->create('evil.php', 10, 'application/x-php'),
        ])->assertUnprocessable();

        $response = $this->post("/api/conversations/{$conversation->id}/messages", [
            'body' => 'see screenshot',
            'attachment' => UploadedFile::fake()->image('shot.png'),
        ], ['Accept' => 'application/json'])->assertCreated();
        $attachmentId = $response->json('data.attachments.0.id');

        $this->get("/api/attachments/{$attachmentId}/download")->assertOk();
        Sanctum::actingAs($other);
        $this->get("/api/attachments/{$attachmentId}/download")->assertNotFound();
    }

    public function test_typing_presence_canned_replies_and_stats(): void
    {
        $customer = $this->user(UserRole::Customer, 'c4@test.dev');
        $agent = $this->user(UserRole::Agent, 'a4@test.dev');
        $admin = $this->user(UserRole::Admin, 'admin@test.dev');
        $conversation = Conversation::create([
            'customer_id' => $customer->id, 'subject' => 'Old urgent', 'priority' => 'urgent',
            'last_message_at' => now()->subHours(3),
        ]);
        $conversation->forceFill(['created_at' => now()->subHours(3)])->save();

        Sanctum::actingAs($agent);
        $this->postJson("/api/conversations/{$conversation->id}/typing")->assertOk();
        $this->postJson('/api/heartbeat')->assertOk();
        $this->assertTrue($agent->fresh()->isOnline());

        Sanctum::actingAs($customer);
        $detail = $this->getJson("/api/conversations/{$conversation->id}")->assertOk();
        $this->assertContains($agent->name, $detail->json('data.typing'));
        $this->assertTrue($detail->json('data.sla_breached')); // urgent first response = 1h, no reply in 3h
        $this->getJson('/api/canned-replies')->assertForbidden();
        $this->getJson('/api/admin/stats')->assertForbidden();

        Sanctum::actingAs($agent);
        $this->postJson('/api/canned-replies', ['title' => 'Hi', 'body' => 'Hello there'])->assertCreated();
        $this->getJson('/api/canned-replies')->assertOk()->assertJsonPath('data.0.title', 'Hi');
        $stats = $this->getJson('/api/admin/stats')->assertOk();
        $this->assertSame(1, $stats->json('data.sla_breached'));
        $this->assertSame(1, $stats->json('data.unassigned'));
        $this->assertSame(1, $stats->json('data.active_by_priority.urgent'));

        // Only admin creates staff accounts.
        $this->postJson('/api/admin/users', [
            'name' => 'New Agent', 'email' => 'na@test.dev', 'password' => 'password123', 'role' => 'agent',
        ])->assertForbidden();
        Sanctum::actingAs($admin);
        $this->postJson('/api/admin/users', [
            'name' => 'New Agent', 'email' => 'na@test.dev', 'password' => 'password123', 'role' => 'agent',
        ])->assertCreated()->assertJsonPath('data.role', 'agent');
    }
}
