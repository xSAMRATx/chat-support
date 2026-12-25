<?php
use App\Models\Conversation;
use App\Models\User;
use Illuminate\Support\Facades\Broadcast;
// Only the customer who owns the ticket, or staff, may listen to a conversation.
Broadcast::channel('conversation.{conversationId}', function (User $user, int $conversationId): bool {
 $conversation = Conversation::find($conversationId);
 return $conversation !== null && $conversation->visibleTo($user);
});
