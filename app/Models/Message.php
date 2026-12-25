<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
class Message extends Model {
 protected $fillable=['conversation_id','sender_id','body','is_internal_note','read_at'];
 protected function casts(): array { return ['is_internal_note'=>'boolean','read_at'=>'datetime']; }
 public function conversation(): BelongsTo { return $this->belongsTo(Conversation::class); }
 public function sender(): BelongsTo { return $this->belongsTo(User::class,'sender_id'); }
 public function attachments(): HasMany { return $this->hasMany(Attachment::class); }
}
