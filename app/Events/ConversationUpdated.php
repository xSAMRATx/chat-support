<?php
namespace App\Events;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
class ConversationUpdated implements ShouldBroadcastNow {
 use Dispatchable, InteractsWithSockets, SerializesModels;
 public function __construct(public int $conversationId, public string $action) {}
 public function broadcastOn(): array { return [new PrivateChannel('conversation.'.$this->conversationId), new PrivateChannel('staff')]; }
}
