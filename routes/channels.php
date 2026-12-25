<?php
use App\Models\Conversation;
use App\Models\User;
use Illuminate\Support\Facades\Broadcast;
// Internal-note activity: staff only, the customer must not even see it happen.
// Registered first: Laravel channel patterns are not end-anchored, so
// 'conversation.{id}' would otherwise also match 'conversation.{id}.staff'.
Broadcast::channel('conversation.{conversationId}.staff', function (User $user, int $conversationId): bool {
 return $user->isStaff() && Conversation::whereKey($conversationId)->exists();
});
// Only the customer who owns the ticket, or staff, may listen to a conversation.
Broadcast::channel('conversation.{conversationId}', function (User $user, int $conversationId): bool {
 $conversation = Conversation::find($conversationId);
 return $conversation !== null && $conversation->visibleTo($user);
});
// Staff inbox: new tickets / replies bump the list without opening the ticket.
Broadcast::channel('staff', fn (User $user): bool => $user->isStaff());
