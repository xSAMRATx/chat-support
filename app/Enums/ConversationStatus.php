<?php
namespace App\Enums;
enum ConversationStatus: string {
 case Open='open'; case Pending='pending'; case Resolved='resolved'; case Closed='closed';
 public function isActive(): bool { return in_array($this,[self::Open,self::Pending],true); }
}
