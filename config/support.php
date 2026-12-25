<?php
return [
 // Center of truth for SLA: hours to first response / resolution, per priority.
 'sla'=>[
  'urgent'=>['first_response'=>1,'resolution'=>4],
  'high'=>['first_response'=>4,'resolution'=>24],
  'normal'=>['first_response'=>24,'resolution'=>72],
  'low'=>['first_response'=>72,'resolution'=>168],
 ],
 'categories'=>['general','billing','technical','account','feature-request'],
 'attachment'=>['max_kb'=>5120,'mimes'=>['jpg','jpeg','png','gif','webp','pdf','txt']],
 'presence_online_seconds'=>120,
 // Cursor page sizes (single source): inbox list and chat history.
 'pagination'=>['conversations_per_page'=>30,'messages_per_page'=>50,'max_per_page'=>100],
];
