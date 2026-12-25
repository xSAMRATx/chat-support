<?php
namespace App\Events;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
class MessageSent implements ShouldBroadcastNow {
 use Dispatchable, InteractsWithSockets, SerializesModels;
 public function __construct(public int $conversationId, public int $messageId) {}
 public function broadcastOn(): array { return [new PrivateChannel('conversation.'.$this->conversationId)]; }
}
