<?php
namespace App\Http\Controllers\Api;
use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\User;
use Illuminate\Http\JsonResponse;
abstract class ApiController extends Controller {
 protected function ok(mixed $data, string $message = 'Success', int $status = 200): JsonResponse {
  return response()->json(['message'=>$message,'data'=>$data], $status);
 }
 // Email is private: only the account owner (auth responses) sees it, never the other side of a ticket.
 protected function userData(User $user, bool $withEmail = false): array {
  return ['id'=>$user->id,'name'=>$user->name,'email'=>$withEmail ? $user->email : null,'role'=>$user->role->value,'is_online'=>$user->isOnline(),'last_seen_at'=>$user->last_seen_at];
 }
 protected function conversationData(Conversation $c, ?User $viewer = null): array {
  $unread = (int) ($c->getAttribute('unread_count') ?? 0);
  if ($viewer !== null && $c->getAttribute('unread_count') === null) {
   // Unread means "from the other side": staff count customer messages, customers count staff replies.
   $unread = $c->messages()->whereNull('read_at')
    ->when($viewer->isStaff(),
        fn ($q) => $q->whereHas('sender', fn ($s) => $s->where('role', UserRole::Customer->value)),
        fn ($q) => $q->where('sender_id','!=',$viewer->id)->where('is_internal_note', false))
    ->count();
  }
  return [
   'id'=>$c->id,'subject'=>$c->subject,'category'=>$c->category,
   'status'=>$c->status->value,'priority'=>$c->priority->value,
   'customer'=>$c->relationLoaded('customer') && $c->customer ? $this->userData($c->customer) : null,
   'agent'=>$c->relationLoaded('agent') && $c->agent ? $this->userData($c->agent) : null,
   'sla_due_at'=>$c->sla_due_at,'sla_breached'=>$c->isSlaBreached(),
   'first_response_at'=>$c->first_response_at,'resolved_at'=>$c->resolved_at,
   'last_message_at'=>$c->last_message_at,'unread_count'=>$unread,'created_at'=>$c->created_at,
  ];
 }
 protected function messageData(Message $m): array {
  return [
   'id'=>$m->id,'conversation_id'=>$m->conversation_id,'body'=>$m->body,
   'is_internal_note'=>(bool) $m->is_internal_note,'read_at'=>$m->read_at,'created_at'=>$m->created_at,
   'sender'=>$m->relationLoaded('sender') && $m->sender ? $this->userData($m->sender) : null,
   'attachments'=>$m->relationLoaded('attachments') ? $m->attachments->map(fn ($a) => [
    'id'=>$a->id,'original_name'=>$a->original_name,'mime_type'=>$a->mime_type,'size'=>$a->size,
   ])->values() : [],
  ];
 }
}
