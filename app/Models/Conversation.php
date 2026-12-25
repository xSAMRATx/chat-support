<?php
namespace App\Models;
use App\Enums\ConversationStatus;
use App\Enums\Priority;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
class Conversation extends Model {
 protected $fillable=['customer_id','assigned_agent_id','subject','category','status','priority','sla_due_at','first_response_at','resolved_at','last_message_at'];
 protected function casts(): array { return ['status'=>ConversationStatus::class,'priority'=>Priority::class,'sla_due_at'=>'datetime','first_response_at'=>'datetime','resolved_at'=>'datetime','last_message_at'=>'datetime']; }
 public function customer(): BelongsTo { return $this->belongsTo(User::class,'customer_id'); }
 public function agent(): BelongsTo { return $this->belongsTo(User::class,'assigned_agent_id'); }
 public function messages(): HasMany { return $this->hasMany(Message::class)->orderBy('id'); }
 public function isSlaBreached(): bool {
  if (! $this->status->isActive()) return false;
  $deadline = $this->first_response_at ? $this->sla_due_at : $this->created_at->copy()->addHours($this->priority->slaHours()['first_response']);
  return now()->gt($deadline);
 }
 public function visibleTo(User $user): bool { return $user->isStaff() || $this->customer_id===$user->id; }
}
