<?php
namespace App\Events;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
class UserTyping implements ShouldBroadcastNow {
 use Dispatchable, InteractsWithSockets, SerializesModels;
 public function __construct(public int $conversationId, public int $userId, public string $userName, public bool $staffOnly = false) {}
 public function broadcastOn(): array { return [new PrivateChannel('conversation.'.$this->conversationId.($this->staffOnly ? '.staff' : ''))]; }
}
