export const money = (cents:number, currency='usd') => new Intl.NumberFormat('en-US',{style:'currency',currency}).format(cents/100);
export const dateTime = (iso:string|null) => iso ? new Date(iso).toLocaleString('en-GB',{day:'2-digit',month:'short',hour:'2-digit',minute:'2-digit'}) : '—';
export const dateOnly = (iso:string|null) => iso ? new Date(iso+'T00:00:00').toLocaleDateString('en-GB',{day:'2-digit',month:'short',year:'numeric'}) : '—';
