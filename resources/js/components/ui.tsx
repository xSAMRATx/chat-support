
import { ButtonHTMLAttributes, InputHTMLAttributes, ReactNode, SelectHTMLAttributes, TextareaHTMLAttributes, useEffect } from 'react';

export function buttonClass(variant:'primary'|'secondary'|'ghost'='primary', className=''): string {
  const styles = {
    primary:'bg-brand-600 text-white hover:bg-brand-700 disabled:opacity-50',
    secondary:'bg-white dark:bg-zinc-900 border border-zinc-300 dark:border-zinc-700 hover:border-brand-600 disabled:opacity-50',
    ghost:'hover:bg-zinc-100 dark:hover:bg-zinc-800',
  }[variant];
  return `inline-flex items-center justify-center gap-2 rounded-xl px-4 py-2.5 text-sm font-semibold transition ${styles} ${className}`;
}
export function Button({ variant='primary', className='', ...props }: ButtonHTMLAttributes<HTMLButtonElement> & { variant?:'primary'|'secondary'|'ghost' }) {
  return <button className={buttonClass(variant, className)} {...props} />;
}
export function Input({ label, className='', ...props }: InputHTMLAttributes<HTMLInputElement> & { label?:string }) {
  return <label className="block">{label && <span className="mb-1 block text-sm font-medium">{label}</span>}
    <input className={`w-full rounded-xl border border-zinc-300 bg-white px-3.5 py-2.5 text-sm outline-none focus:border-brand-600 focus:ring-2 focus:ring-brand-100 dark:border-zinc-700 dark:bg-zinc-900 dark:focus:ring-brand-700/30 ${className}`} {...props} /></label>;
}
export function Select({ label, children, className='', ...props }: SelectHTMLAttributes<HTMLSelectElement> & { label?:string }) {
  return <label className="block">{label && <span className="mb-1 block text-sm font-medium">{label}</span>}
    <select className={`w-full rounded-xl border border-zinc-300 bg-white px-3.5 py-2.5 text-sm outline-none focus:border-brand-600 dark:border-zinc-700 dark:bg-zinc-900 ${className}`} {...props}>{children}</select></label>;
}
export function Badge({ children, tone='zinc' }: { children:ReactNode; tone?:'zinc'|'green'|'amber'|'red'|'blue' }) {
  const tones={zinc:'bg-zinc-100 text-zinc-700 dark:bg-zinc-800 dark:text-zinc-300',green:'bg-brand-50 text-brand-700 dark:bg-brand-700/20 dark:text-brand-100',amber:'bg-amber-50 text-amber-700 dark:bg-amber-500/10 dark:text-amber-300',red:'bg-red-50 text-red-700 dark:bg-red-500/10 dark:text-red-300',blue:'bg-blue-50 text-blue-700 dark:bg-blue-500/10 dark:text-blue-300'};
  return <span className={`inline-flex rounded-full px-2.5 py-1 text-xs font-semibold capitalize ${tones[tone]}`}>{children}</span>;
}
export function statusTone(status:string): 'green'|'amber'|'red'|'blue'|'zinc' {
  if (['resolved','open'].includes(status)) return 'green';
  if (['pending','high'].includes(status)) return 'amber';
  if (['urgent','closed'].includes(status)) return 'red';
  if (status === 'normal') return 'blue';
  return 'zinc';
}
export function Card({ children, className='' }: { children:ReactNode; className?:string }) {
  return <div className={`rounded-2xl border border-zinc-200 bg-white shadow-sm dark:border-zinc-800 dark:bg-zinc-900 ${className}`}>{children}</div>;
}
export function EmptyState({ title, text }: { title:string; text?:string }) {
  return <Card className="p-10 text-center"><p className="text-lg font-bold">{title}</p>{text && <p className="mt-1 text-sm text-zinc-500">{text}</p>}</Card>;
}
export function Pagination({ page, lastPage, onPage }: { page:number; lastPage:number; onPage:(p:number)=>void }) {
  if (lastPage<=1) return null;
  return <div className="mt-8 flex items-center justify-center gap-2">
    <Button variant="secondary" disabled={page<=1} onClick={()=>onPage(page-1)}>Prev</Button>
    <span className="text-sm text-zinc-500">Page {page} of {lastPage}</span>
    <Button variant="secondary" disabled={page>=lastPage} onClick={()=>onPage(page+1)}>Next</Button></div>;
}
export function Modal({ open, title, onClose, children }: { open:boolean; title:string; onClose:()=>void; children:ReactNode }) {
  useEffect(() => {
    if (!open) return;
    const onKey = (e: KeyboardEvent) => { if (e.key === 'Escape') onClose(); };
    document.addEventListener('keydown', onKey);
    return () => document.removeEventListener('keydown', onKey);
  }, [open, onClose]);
  if (!open) return null;
  return <div className="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4" onClick={onClose}>
    <div role="dialog" aria-modal="true" aria-label={title} className="max-h-[90vh] w-full max-w-lg overflow-y-auto rounded-2xl bg-white p-6 dark:bg-zinc-900" onClick={(e)=>e.stopPropagation()}>
      <div className="mb-4 flex items-center justify-between"><h2 className="text-lg font-bold">{title}</h2>
      <button onClick={onClose} className="rounded-lg px-2 py-1 hover:bg-zinc-100 dark:hover:bg-zinc-800" aria-label="Close">✕</button></div>
      {children}</div></div>;
}

export function Textarea({ label, className='', ...props }: TextareaHTMLAttributes<HTMLTextAreaElement> & { label?:string }) {
  return <label className="block">{label && <span className="mb-1 block text-sm font-medium">{label}</span>}
    <textarea className={`w-full rounded-xl border border-zinc-300 bg-white px-3.5 py-2.5 text-sm outline-none focus:border-brand-600 focus:ring-2 focus:ring-brand-100 dark:border-zinc-700 dark:bg-zinc-900 dark:focus:ring-brand-700/30 ${className}`} {...props} /></label>;
}
export function StatCard({ label, value, hint }: { label:string; value:string|number; hint?:string }) {
  return <Card className="p-5"><p className="text-sm text-zinc-500">{label}</p><p className="mt-1 text-3xl font-extrabold">{value}</p>{hint && <p className="mt-1 text-xs text-zinc-500">{hint}</p>}</Card>;
}
