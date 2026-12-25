import { FormEvent, useEffect, useRef, useState } from 'react';
import { Link, useNavigate } from 'react-router-dom';
import { useInfiniteQuery, useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { api, apiError, downloadFile } from '../lib/api';
import { useAuth } from '../lib/auth';
import { getEcho } from '../lib/echo';
import { dateTime } from '../lib/format';
import { Agent, CannedReply, Conversation, CursorPage, Message, Meta, Stats } from '../lib/types';
import { Badge, Button, Card, EmptyState, Input, Modal, Select, StatCard, Textarea, buttonClass, statusTone } from '../components/ui';


export function Landing() {
  const { user } = useAuth();
  return (
    <main className="mx-auto max-w-5xl px-4 py-16 text-center">
      <Badge tone="green">Laravel Reverb · real-time</Badge>
      <h1 className="mt-4 text-4xl font-extrabold sm:text-5xl">SupportDesk</h1>
      <p className="mx-auto mt-4 max-w-2xl text-zinc-500">
        Real-time support tickets and chat: typing indicators, presence, read receipts,
        safe attachments, internal notes, canned replies, SLA tracking and admin stats.
        Websockets when Reverb runs, smart polling fallback when it does not.
      </p>
      <div className="mt-8 flex justify-center gap-3">
        <Link to={user ? '/inbox' : '/register'} className={buttonClass()}>{user ? 'Open inbox' : 'Create free account'}</Link>
        {!user && <Link to="/login" className={buttonClass('secondary')}>Login</Link>}
      </div>
      <div className="mt-12 grid gap-4 text-left sm:grid-cols-3">
        {[['Real-time chat', 'Reverb private channels per conversation, with 3-second polling fallback.'],
          ['Agent workflow', 'Claim, assign, internal notes, canned replies and presence.'],
          ['SLA & stats', 'Priority-based SLA deadlines, breach flags and admin statistics.']].map(([t, d]) => (
          <Card key={t} className="p-5"><h3 className="font-bold">{t}</h3><p className="mt-1 text-sm text-zinc-500">{d}</p></Card>
        ))}
      </div>
      <p className="mt-10 text-sm text-zinc-500">Demo (password <code>password</code>): admin@supportdesk.test · agent@supportdesk.test · customer@supportdesk.test</p>
    </main>
  );
}

export function AuthPage({ mode }: { mode: 'login' | 'register' }) {
  const { login, register } = useAuth();
  const navigate = useNavigate();
  const [form, setForm] = useState({ name: '', email: '', password: '', confirm: '' });
  const [error, setError] = useState('');
  const [submitting, setSubmitting] = useState(false);
  const submit = async (e: FormEvent) => {
    e.preventDefault(); setError(''); setSubmitting(true);
    try {
      if (mode === 'login') await login(form.email, form.password);
      else await register(form.name, form.email, form.password, form.confirm);
      navigate('/inbox');
    } catch (err) { setError(apiError(err)); } finally { setSubmitting(false); }
  };
  return (
    <main className="mx-auto max-w-md px-4 py-16">
      <Card className="p-6">
        <h1 className="text-2xl font-extrabold">{mode === 'login' ? 'Welcome back' : 'Create account'}</h1>
        <p className="mt-1 text-sm text-zinc-500">{mode === 'register' ? 'New accounts are customers. Agents are created by an admin.' : 'Login to your support inbox.'}</p>
        <form onSubmit={submit} className="mt-5 space-y-4">
          {mode === 'register' && <Input label="Name" required value={form.name} onChange={(e) => setForm({ ...form, name: e.target.value })} />}
          <Input label="Email" type="email" required value={form.email} onChange={(e) => setForm({ ...form, email: e.target.value })} />
          <Input label="Password" type="password" required value={form.password} onChange={(e) => setForm({ ...form, password: e.target.value })} />
          {mode === 'register' && <Input label="Confirm password" type="password" required value={form.confirm} onChange={(e) => setForm({ ...form, confirm: e.target.value })} />}
          {error && <p role="alert" className="rounded-xl bg-red-50 p-3 text-sm text-red-700 dark:bg-red-500/10 dark:text-red-300">{error}</p>}
          <Button className="w-full" type="submit" disabled={submitting}>{mode === 'login' ? 'Login' : 'Register'}</Button>
        </form>
        <p className="mt-4 text-center text-sm text-zinc-500">
          {mode === 'login' ? <>No account? <Link className="font-semibold text-brand-600" to="/register">Register</Link></>
            : <>Already registered? <Link className="font-semibold text-brand-600" to="/login">Login</Link></>}
        </p>
      </Card>
    </main>
  );
}

export function InboxPage() {
  const { user } = useAuth();
  const queryClient = useQueryClient();
  const staff = user !== null && user.role !== 'customer';
  const [selectedId, setSelectedId] = useState<number | null>(null);
  const [status, setStatus] = useState('');
  const [search, setSearch] = useState('');
  const [showNew, setShowNew] = useState(false);
  const [showStats, setShowStats] = useState(false);
  const [error, setError] = useState('');
  const [echoReady] = useState(() => getEcho() !== null);
  const meta = useQuery({ queryKey: ['meta'], queryFn: async () => (await api.get('/meta')).data.data as Meta, staleTime: Infinity });

  // Presence heartbeat.
  useEffect(() => {
    const beat = () => { api.post('/heartbeat').catch(() => undefined); };
    beat();
    const id = setInterval(beat, 45_000);
    return () => clearInterval(id);
  }, []);

  // Cursor pages: reply bumps reorder the inbox, offset pages would repeat rows.
  const list = useInfiniteQuery({
    queryKey: ['conversations', status, search],
    initialPageParam: null as string | null,
    queryFn: async ({ pageParam }) => (await api.get('/conversations', {
      params: { status: status || undefined, q: search || undefined, cursor: pageParam ?? undefined },
    })).data.data as CursorPage<Conversation>,
    getNextPageParam: (last) => last.next_cursor ?? undefined,
    refetchInterval: echoReady ? 15000 : 5000, // Reverb pushes instantly; polling is only the fallback
  });
  const conversations = [...new Map((list.data?.pages ?? []).flatMap((p) => p.data).map((c) => [c.id, c])).values()];
  const detail = useQuery({
    queryKey: ['conversation', selectedId],
    enabled: selectedId !== null,
    queryFn: async () => (await api.get(`/conversations/${selectedId}`)).data.data as Conversation,
    refetchInterval: echoReady ? 15000 : 3000,
  });

  // Reverb subscription (no-op without VITE_REVERB_APP_KEY).
  useEffect(() => {
    if (selectedId === null) return;
    const echo = getEcho();
    if (!echo) return;
    const refresh = () => {
      queryClient.invalidateQueries({ queryKey: ['conversation', selectedId] });
      queryClient.invalidateQueries({ queryKey: ['conversations'] });
    };
    echo.private(`conversation.${selectedId}`)
      .listen('MessageSent', refresh).listen('ConversationUpdated', refresh).listen('UserTyping', refresh);
    if (staff) {
      echo.private(`conversation.${selectedId}.staff`).listen('MessageSent', refresh).listen('UserTyping', refresh);
    }
    return () => { echo.leave(`conversation.${selectedId}`); echo.leave(`conversation.${selectedId}.staff`); };
  }, [selectedId, staff, queryClient]);

  // Staff inbox bumps on new tickets/replies even with no ticket open.
  useEffect(() => {
    if (!staff) return;
    const echo = getEcho();
    if (!echo) return;
    const refresh = () => queryClient.invalidateQueries({ queryKey: ['conversations'] });
    echo.private('staff').listen('MessageSent', refresh).listen('ConversationUpdated', refresh);
    return () => { echo.leave('staff'); };
  }, [staff, queryClient]);

  useEffect(() => {
    if (selectedId !== null && (detail.data?.unread_count ?? 0) > 0) {
      api.post(`/conversations/${selectedId}/read`).then(() => {
        queryClient.invalidateQueries({ queryKey: ['conversations'] });
      }).catch(() => undefined);
    }
  }, [selectedId, detail.data?.unread_count, queryClient]);

  const refreshAll = () => {
    queryClient.invalidateQueries({ queryKey: ['conversations'] });
    queryClient.invalidateQueries({ queryKey: ['conversation', selectedId] });
  };
  const act = useMutation({
    mutationFn: async (fn: () => Promise<unknown>) => fn(),
    onSuccess: refreshAll,
    onError: (e) => setError(apiError(e)),
  });

  return (
    <main className="mx-auto max-w-7xl px-4 py-6">
      <div className="flex flex-wrap items-center justify-between gap-3">
        <div>
          <h1 className="text-2xl font-extrabold">{staff ? 'Agent inbox' : 'My tickets'}</h1>
          <p className="text-sm text-zinc-500">{user?.name} · <span className="capitalize">{user?.role}</span> · live updates {echoReady ? 'via Reverb' : 'via polling'}</p>
        </div>
        <div className="flex gap-2">
          {staff && <Button variant="secondary" onClick={() => setShowStats(!showStats)}>{showStats ? 'Hide stats' : 'Stats'}</Button>}
          <Button onClick={() => setShowNew(true)}>New ticket</Button>
        </div>
      </div>
      {error && <p role="alert" className="mt-3 rounded-xl bg-red-50 p-3 text-sm text-red-700 dark:bg-red-500/10 dark:text-red-300">{error}</p>}
      {staff && showStats && <StatsPanel />}
      <div className="mt-5 grid gap-4 lg:grid-cols-[380px_1fr]">
        <Card className="p-3">
          <div className="flex gap-2">
            <Input placeholder="Search subject…" aria-label="Search subject" value={search} onChange={(e) => setSearch(e.target.value)} />
            <Select value={status} onChange={(e) => setStatus(e.target.value)} aria-label="Status filter">
              <option value="">All</option>
              {(meta.data?.statuses ?? []).map((s) => <option key={s} value={s} className="capitalize">{s}</option>)}
            </Select>
          </div>
          <div className="mt-3 space-y-2">
            {list.isLoading && <p className="p-4 text-sm text-zinc-500">Loading…</p>}
            {conversations.length === 0 && !list.isLoading && <EmptyState title="No conversations" text="Create a new ticket to start chatting." />}
            {conversations.map((c) => (
              <button key={c.id} onClick={() => setSelectedId(c.id)}
                className={`w-full rounded-2xl border p-3 text-left transition hover:border-brand-600 ${selectedId === c.id ? 'border-brand-600 bg-brand-50 dark:bg-brand-700/10' : 'border-zinc-200 dark:border-zinc-800'}`}>
                <div className="flex items-start justify-between gap-2">
                  <span className="font-semibold">#{c.id} {c.subject}</span>
                  {c.unread_count > 0 && <Badge tone="red">{c.unread_count} new</Badge>}
                </div>
                <div className="mt-2 flex flex-wrap gap-1.5">
                  <Badge tone={statusTone(c.status)}>{c.status}</Badge>
                  <Badge tone={statusTone(c.priority)}>{c.priority}</Badge>
                  <Badge>{c.category}</Badge>
                  {c.sla_breached && <Badge tone="red">SLA breached</Badge>}
                </div>
                <p className="mt-2 text-xs text-zinc-500">
                  {staff ? c.customer?.name : (c.agent ? `Agent: ${c.agent.name}` : 'Waiting for an agent')} · {dateTime(c.last_message_at)}
                </p>
              </button>
            ))}
          </div>
          {list.hasNextPage && (
            <Button variant="secondary" className="mt-3 w-full" disabled={list.isFetchingNextPage}
              onClick={() => list.fetchNextPage()}>
              {list.isFetchingNextPage ? 'Loading…' : 'Load older conversations'}
            </Button>)}
        </Card>
        {selectedId === null || !detail.data
          ? <EmptyState title="Select a conversation" text="Pick a ticket from the list, or create a new one." />
          : <ChatPane key={detail.data.id} conversation={detail.data} staff={staff} meta={meta.data} onAct={(fn) => act.mutateAsync(fn).then(() => true).catch(() => false)} />}
      </div>
      <NewTicketModal open={showNew} meta={meta.data} onClose={() => setShowNew(false)} onCreated={(id) => { setShowNew(false); setSelectedId(id); refreshAll(); }} />
    </main>
  );
}

function StatsPanel() {
  const stats = useQuery({ queryKey: ['stats'], queryFn: async () => (await api.get('/admin/stats')).data.data as Stats, refetchInterval: 10000 });
  const agents = useQuery({ queryKey: ['agents'], queryFn: async () => (await api.get('/agents')).data.data as Agent[], refetchInterval: 10000 });
  if (!stats.data) return <p className="mt-4 text-sm text-zinc-500">Loading stats…</p>;
  const s = stats.data;
  return (
    <div className="mt-5">
      <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
        <StatCard label="Open + pending" value={(s.by_status.open ?? 0) + (s.by_status.pending ?? 0)} hint={`${s.unassigned} unassigned`} />
        <StatCard label="SLA breached" value={s.sla_breached} hint="Active tickets past deadline" />
        <StatCard label="Avg first response" value={s.avg_first_response_minutes === null ? '—' : `${s.avg_first_response_minutes} min`} />
        <StatCard label="Resolved today" value={s.resolved_today} hint={`${s.agents_online} agent(s) online`} />
      </div>
      <Card className="mt-4 p-4">
        <h3 className="font-bold">Agents</h3>
        <div className="mt-2 flex flex-wrap gap-2">
          {agents.data?.map((a) => (
            <span key={a.id} className="inline-flex items-center gap-2 rounded-full border border-zinc-200 px-3 py-1.5 text-sm dark:border-zinc-800">
              <span aria-hidden="true" className={`h-2.5 w-2.5 rounded-full ${a.is_online ? 'bg-emerald-500' : 'bg-zinc-300'}`} />
              <span className="sr-only">{a.is_online ? 'online' : 'offline'}</span>
              {a.name} · {a.open_count} open
            </span>
          ))}
        </div>
      </Card>
    </div>
  );
}

function ChatPane({ conversation, staff, meta, onAct }: { conversation: Conversation; staff: boolean; meta?: Meta; onAct: (fn: () => Promise<unknown>) => Promise<boolean> }) {
  const { user } = useAuth();
  const [body, setBody] = useState('');
  const [note, setNote] = useState(false);
  const [file, setFile] = useState<File | null>(null);
  const [showCanned, setShowCanned] = useState(false);
  const [sending, setSending] = useState(false);
  const agents = useQuery({ queryKey: ['agents'], enabled: staff, queryFn: async () => (await api.get('/agents')).data.data as Agent[] });
  const [older, setOlder] = useState<Message[]>([]);
  const [olderCursor, setOlderCursor] = useState<string | null>(conversation.messages_next_cursor ?? null);
  const [loadingOlder, setLoadingOlder] = useState(false);
  const messages = [...new Map([...older, ...(conversation.messages ?? [])].map((m) => [m.id, m])).values()]
    .sort((a, b) => a.id - b.id);
  const loadOlder = async () => {
    if (!olderCursor || loadingOlder) return;
    setLoadingOlder(true);
    try {
      const page = (await api.get(`/conversations/${conversation.id}/messages`, { params: { cursor: olderCursor } })).data.data as CursorPage<Message>;
      setOlder((prev) => [...page.data, ...prev]);
      setOlderCursor(page.next_cursor);
    } catch { /* keep cursor: user can retry */ } finally { setLoadingOlder(false); }
  };
  const bottomRef = useRef<HTMLDivElement>(null);
  const typingSent = useRef(0);

  useEffect(() => { bottomRef.current?.scrollIntoView({ behavior: 'smooth' }); }, [messages[messages.length - 1]?.id]);

  const send = async (e: FormEvent) => {
    e.preventDefault();
    if ((!body.trim() && !file) || sending) return;
    const form = new FormData();
    if (body.trim()) form.append('body', body.trim());
    if (note) form.append('is_internal_note', '1');
    if (file) form.append('attachment', file);
    setSending(true);
    const ok = await onAct(() => api.post(`/conversations/${conversation.id}/messages`, form));
    setSending(false);
    if (ok) { setBody(''); setFile(null); setNote(false); }
  };
  const onType = (value: string) => {
    setBody(value);
    const now = Date.now();
    if (now - typingSent.current > 3000) {
      typingSent.current = now;
      api.post(`/conversations/${conversation.id}/typing`, { is_internal_note: note }).catch(() => undefined);
    }
  };

  return (
    <Card className="flex min-h-[560px] flex-col">
      <div className="border-b border-zinc-200 p-4 dark:border-zinc-800">
        <div className="flex flex-wrap items-center justify-between gap-2">
          <h2 className="font-bold">#{conversation.id} {conversation.subject}</h2>
          <div className="flex flex-wrap gap-1.5">
            <Badge tone={statusTone(conversation.status)}>{conversation.status}</Badge>
            <Badge tone={statusTone(conversation.priority)}>{conversation.priority}</Badge>
            {conversation.sla_breached && <Badge tone="red">SLA breached</Badge>}
          </div>
        </div>
        <p className="mt-1 text-xs text-zinc-500">
          Customer: {conversation.customer?.name} · Agent: {conversation.agent?.name ?? 'unassigned'}
          {conversation.agent && (conversation.agent.is_online ? ' (online)' : ' (offline)')} · SLA due {dateTime(conversation.sla_due_at)}
        </p>
        <div className="mt-3 flex flex-wrap gap-2">
          {staff && conversation.agent?.id !== user?.id && (
            <Button variant="secondary" onClick={() => onAct(() => api.post(`/conversations/${conversation.id}/claim`))}>Claim</Button>)}
          {staff && (meta?.statuses ?? []).map((s) => (
            <Button key={s} variant={conversation.status === s ? 'primary' : 'ghost'}
              onClick={() => onAct(() => api.patch(`/conversations/${conversation.id}`, { status: s }))}>
              <span className="capitalize">{s}</span>
            </Button>))}
          {staff && (
            <Select value={conversation.priority} aria-label="Priority"
              onChange={(e) => onAct(() => api.patch(`/conversations/${conversation.id}`, { priority: e.target.value }))}>
              {(meta?.priorities ?? []).map((p) => <option key={p} value={p} className="capitalize">{p}</option>)}
            </Select>)}
          {staff && (
            <Select value={conversation.agent?.id ?? ''} aria-label="Assign agent"
              onChange={(e) => onAct(() => api.patch(`/conversations/${conversation.id}`, { assigned_agent_id: e.target.value ? Number(e.target.value) : null }))}>
              <option value="">Unassigned</option>
              {(agents.data ?? []).map((a) => <option key={a.id} value={a.id}>{a.name}{a.is_online ? ' (online)' : ''}</option>)}
            </Select>)}
          {!staff && conversation.status !== 'closed' && (
            <Button variant="secondary" onClick={() => onAct(() => api.patch(`/conversations/${conversation.id}`, { status: 'closed' }))}>Close ticket</Button>)}
          {!staff && conversation.status === 'closed' && (
            <Button variant="secondary" onClick={() => onAct(() => api.patch(`/conversations/${conversation.id}`, { status: 'open' }))}>Reopen</Button>)}
        </div>
      </div>
      <div className="flex-1 space-y-3 overflow-y-auto p-4">
        {olderCursor && (
          <div className="text-center">
            <Button variant="secondary" disabled={loadingOlder} onClick={loadOlder}>
              {loadingOlder ? 'Loading…' : 'Load older messages'}
            </Button>
          </div>)}
        {messages.map((m) => {
          const mine = m.sender?.id === user?.id;
          return (
            <div key={m.id} className={`flex ${mine ? 'justify-end' : 'justify-start'}`}>
              <div className={`max-w-[80%] rounded-2xl px-4 py-2.5 text-sm ${
                m.is_internal_note ? 'bg-amber-100 text-amber-900 dark:bg-amber-500/15 dark:text-amber-200'
                : mine ? 'bg-brand-600 text-white' : 'bg-zinc-100 dark:bg-zinc-800'}`}>
                <p className="text-xs font-semibold opacity-80">
                  {m.sender?.name} · <span className="capitalize">{m.sender?.role}</span>
                  {m.is_internal_note && ' · internal note'}
                </p>
                {m.body && <p className="mt-0.5 whitespace-pre-wrap">{m.body}</p>}
                {m.attachments.map((a) => (
                  <button key={a.id} onClick={() => downloadFile(`/attachments/${a.id}/download`, a.original_name)}
                    className="mt-1 block underline">📎 {a.original_name} ({Math.max(1, Math.round(a.size / 1024))} KB)</button>
                ))}
                <p className="mt-1 text-right text-[11px] opacity-70">
                  {dateTime(m.created_at)}{mine && !m.is_internal_note ? (m.read_at ? ' · Read ✓✓' : ' · Sent ✓') : ''}
                </p>
              </div>
            </div>
          );
        })}
        {(conversation.typing?.length ?? 0) > 0 && (
          <p aria-live="polite" className="text-sm italic text-zinc-500">{conversation.typing!.join(', ')} is typing…</p>)}
        <div ref={bottomRef} />
      </div>
      {staff && showCanned && <CannedPanel onPick={(text) => { setBody(text); setShowCanned(false); }} />}
      <form onSubmit={send} className="border-t border-zinc-200 p-4 dark:border-zinc-800">
        <Textarea placeholder={note ? 'Internal note (staff only)…' : 'Write a message…'} rows={2} value={body}
          onChange={(e) => onType(e.target.value)} />
        <div className="mt-2 flex flex-wrap items-center gap-2">
          <label className="cursor-pointer rounded-xl border border-zinc-300 px-3 py-2 text-sm dark:border-zinc-700">
            {file ? file.name : 'Attach file'}
            <input type="file" className="hidden" accept={(meta?.attachment_mimes ?? []).map((m) => `.${m}`).join(',')}
              onChange={(e) => setFile(e.target.files?.[0] ?? null)} />
          </label>
          {staff && <Button type="button" variant="secondary" onClick={() => setShowCanned(!showCanned)}>Canned replies</Button>}
          {staff && (
            <label className="flex items-center gap-2 text-sm">
              <input type="checkbox" checked={note} onChange={(e) => setNote(e.target.checked)} /> Internal note
            </label>)}
          <Button type="submit" className="ml-auto" disabled={conversation.status === 'closed' || sending}>{sending ? 'Sending…' : 'Send'}</Button>
        </div>
        {conversation.status === 'closed' && <p className="mt-2 text-xs text-zinc-500">This conversation is closed.</p>}
      </form>
    </Card>
  );
}

function CannedPanel({ onPick }: { onPick: (text: string) => void }) {
  const queryClient = useQueryClient();
  const [title, setTitle] = useState('');
  const [text, setText] = useState('');
  const [error, setError] = useState('');
  const replies = useQuery({ queryKey: ['canned'], queryFn: async () => (await api.get('/canned-replies')).data.data as CannedReply[] });
  const save = async () => {
    if (!title.trim() || !text.trim()) return;
    try {
      await api.post('/canned-replies', { title, body: text });
      setTitle(''); setText(''); setError('');
      queryClient.invalidateQueries({ queryKey: ['canned'] });
    } catch (err) { setError(apiError(err)); }
  };
  return (
    <div className="border-t border-zinc-200 p-4 dark:border-zinc-800">
      <div className="flex flex-wrap gap-2">
        {replies.data?.map((r) => (
          <span key={r.id} className="inline-flex items-center gap-1">
            <Button variant="secondary" onClick={() => onPick(r.body)}>{r.title}</Button>
            <button aria-label={`Delete ${r.title}`} className="px-1 text-zinc-400 hover:text-red-600"
              onClick={async () => { try { await api.delete(`/canned-replies/${r.id}`); queryClient.invalidateQueries({ queryKey: ['canned'] }); } catch (err) { setError(apiError(err)); } }}>✕</button>
          </span>
        ))}
        {replies.data?.length === 0 && <p className="text-sm text-zinc-500">No canned replies yet.</p>}
      </div>
      {error && <p role="alert" className="mt-2 text-sm text-red-600">{error}</p>}
      <div className="mt-3 flex flex-wrap gap-2">
        <Input placeholder="New reply title" aria-label="New reply title" value={title} onChange={(e) => setTitle(e.target.value)} />
        <Input placeholder="Reply text" aria-label="Reply text" value={text} onChange={(e) => setText(e.target.value)} />
        <Button type="button" variant="secondary" onClick={save}>Save reply</Button>
      </div>
    </div>
  );
}

function NewTicketModal({ open, meta, onClose, onCreated }: { open: boolean; meta?: Meta; onClose: () => void; onCreated: (id: number) => void }) {
  const [form, setForm] = useState({ subject: '', message: '', category: '', priority: '' });
  const [error, setError] = useState('');
  const [submitting, setSubmitting] = useState(false);
  const submit = async (e: FormEvent) => {
    e.preventDefault(); setError(''); setSubmitting(true);
    try {
      const r = await api.post('/conversations', { ...form, category: form.category || undefined, priority: form.priority || undefined });
      setForm({ subject: '', message: '', category: '', priority: '' });
      onCreated(r.data.data.id);
    } catch (err) { setError(apiError(err)); } finally { setSubmitting(false); }
  };
  return (
    <Modal open={open} title="New support ticket" onClose={onClose}>
      <form onSubmit={submit} className="space-y-4">
        <Input label="Subject" required value={form.subject} onChange={(e) => setForm({ ...form, subject: e.target.value })} />
        <div className="grid grid-cols-2 gap-3">
          <Select label="Category" required value={form.category} onChange={(e) => setForm({ ...form, category: e.target.value })}>
            <option value="" disabled>Select category</option>
            {(meta?.categories ?? []).map((c) => <option key={c} value={c} className="capitalize">{c}</option>)}
          </Select>
          <Select label="Priority" required value={form.priority} onChange={(e) => setForm({ ...form, priority: e.target.value })}>
            <option value="" disabled>Select priority</option>
            {(meta?.priorities ?? []).map((p) => <option key={p} value={p} className="capitalize">{p}</option>)}
          </Select>
        </div>
        <Textarea label="Message" required rows={4} value={form.message} onChange={(e) => setForm({ ...form, message: e.target.value })} />
        {error && <p role="alert" className="rounded-xl bg-red-50 p-3 text-sm text-red-700 dark:bg-red-500/10 dark:text-red-300">{error}</p>}
        <Button className="w-full" type="submit" disabled={submitting}>Create ticket</Button>
      </form>
    </Modal>
  );
}
