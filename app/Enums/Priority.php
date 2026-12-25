<?php
namespace App\Enums;
enum Priority: string {
 case Low='low'; case Normal='normal'; case High='high'; case Urgent='urgent';
 public function slaHours(): array { return config('support.sla.'.$this->value); }
}
