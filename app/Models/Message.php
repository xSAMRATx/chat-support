<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class Message extends Model {
 protected $fillable=['conversation_id','sender_id','body','is_internal_note','read_at'];
 protected function casts(): array { return ['is_internal_note'=>'boolean','read_at'=>'datetime']; }
 public function conversation(){ return $this->belongsTo(Conversation::class); }
 public function sender(){ return $this->belongsTo(User::class,'sender_id'); }
 public function attachments(){ return $this->hasMany(Attachment::class); }
}
