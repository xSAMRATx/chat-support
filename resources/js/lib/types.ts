export interface User { id:number; name:string; email:string|null; role:'customer'|'agent'|'admin'; is_online:boolean; last_seen_at:string|null }
export interface Attachment { id:number; original_name:string; mime_type:string|null; size:number }
export interface Message { id:number; conversation_id:number; body:string|null; is_internal_note:boolean; read_at:string|null; created_at:string; sender:User|null; attachments:Attachment[] }
export interface Conversation { id:number; subject:string; category:string; status:string; priority:string; customer:User|null; agent:User|null; sla_due_at:string|null; sla_breached:boolean; first_response_at:string|null; resolved_at:string|null; last_message_at:string|null; unread_count:number; created_at:string; messages?:Message[]; messages_next_cursor?:string|null; typing?:string[] }
export interface CannedReply { id:number; title:string; body:string }
export interface Agent extends User { open_count:number }
export interface Stats { total:number; by_status:Record<string,number>; active_by_priority:Record<string,number>; unassigned:number; sla_breached:number; resolved_today:number; avg_first_response_minutes:number|null; agents_online:number }
export interface Meta { categories:string[]; priorities:string[]; statuses:string[]; attachment_mimes:string[]; attachment_max_kb:number }
export interface CursorPage<T> { data:T[]; next_cursor:string|null }
