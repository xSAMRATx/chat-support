<?php
namespace Database\Seeders;
use App\Enums\ConversationStatus;
use App\Enums\Priority;
use App\Enums\UserRole;
use App\Models\CannedReply;
use App\Models\Conversation;
use App\Models\User;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $admin = User::updateOrCreate(['email' => 'admin@supportdesk.test'],
            ['name' => 'Support Admin', 'password' => 'password', 'role' => UserRole::Admin, 'last_seen_at' => now()]);
        $agent = User::updateOrCreate(['email' => 'agent@supportdesk.test'],
            ['name' => 'Ayesha Agent', 'password' => 'password', 'role' => UserRole::Agent, 'last_seen_at' => now()]);
        User::updateOrCreate(['email' => 'agent2@supportdesk.test'],
            ['name' => 'Rahim Agent', 'password' => 'password', 'role' => UserRole::Agent, 'last_seen_at' => now()->subHours(2)]);
        $customer = User::updateOrCreate(['email' => 'customer@supportdesk.test'],
            ['name' => 'Demo Customer', 'password' => 'password', 'role' => UserRole::Customer, 'last_seen_at' => now()]);

        foreach ([
            ['Greeting', 'Hello! Thanks for contacting support. How can I help you today?'],
            ['Ask for details', 'Could you please share a screenshot and the exact steps so we can reproduce the issue?'],
            ['Resolved check', 'We believe this is fixed now. Please check and let us know if everything works.'],
        ] as [$title, $body]) {
            CannedReply::updateOrCreate(['title' => $title], ['body' => $body, 'created_by' => $agent->id]);
        }

        $samples = [
            ['Cannot login to my account', 'account', Priority::High, ConversationStatus::Pending, $agent,
                'I keep getting an error when I try to login.', 'Sorry for the trouble. Please try resetting your password and tell us if it works.'],
            ['Invoice amount looks wrong', 'billing', Priority::Normal, ConversationStatus::Open, null,
                'My last invoice is higher than expected. Can you check?', null],
            ['Feature request: dark mode export', 'feature-request', Priority::Low, ConversationStatus::Resolved, $agent,
                'Please add export in dark mode reports.', 'Good news — this is now available in the latest release.'],
        ];
        foreach ($samples as [$subject, $category, $priority, $status, $assignee, $first, $reply]) {
            $conversation = Conversation::updateOrCreate(
                ['customer_id' => $customer->id, 'subject' => $subject],
                ['category' => $category, 'priority' => $priority, 'status' => $status,
                 'assigned_agent_id' => $assignee?->id,
                 'sla_due_at' => now()->addHours($priority->slaHours()['resolution']),
                 'first_response_at' => $reply ? now()->subMinutes(30) : null,
                 'resolved_at' => $status === ConversationStatus::Resolved ? now()->subHour() : null,
                 'last_message_at' => now()->subMinutes(20)]
            );
            if ($conversation->messages()->count() === 0) {
                $conversation->messages()->create(['sender_id' => $customer->id, 'body' => $first, 'read_at' => $reply ? now()->subMinutes(25) : null]);
                if ($reply) {
                    $conversation->messages()->create(['sender_id' => $agent->id, 'body' => $reply]);
                }
            }
        }
    }
}
