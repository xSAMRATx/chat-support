<?php
namespace App\Models;
use App\Enums\UserRole;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;
class User extends Authenticatable {
 use HasApiTokens, HasFactory, Notifiable;
 protected $fillable=['name','email','password','role','last_seen_at'];
 protected $hidden=['password','remember_token'];
 protected function casts(): array { return ['email_verified_at'=>'datetime','password'=>'hashed','role'=>UserRole::class,'last_seen_at'=>'datetime']; }
 public function isStaff(): bool { return $this->role->isStaff(); }
 public function isOnline(): bool { return $this->last_seen_at!==null && $this->last_seen_at->gt(now()->subSeconds(config('support.presence_online_seconds'))); }
 public function conversations(){ return $this->hasMany(Conversation::class,'customer_id'); }
 public function assignedConversations(){ return $this->hasMany(Conversation::class,'assigned_agent_id'); }
}
