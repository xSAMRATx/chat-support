import { ReactNode, useEffect, useState } from 'react';
import { Link, useNavigate } from 'react-router-dom';
import { useAuth } from '../lib/auth';
import { Button, buttonClass } from './ui';
export function Layout({ children }: { children: ReactNode }) {
  const { user, logout } = useAuth();
  const navigate = useNavigate();
  const [dark, setDark] = useState(() => localStorage.getItem('supportdesk_theme') === 'dark');
  useEffect(() => {
    document.documentElement.classList.toggle('dark', dark);
    localStorage.setItem('supportdesk_theme', dark ? 'dark' : 'light');
  }, [dark]);
  return (
    <div className="min-h-screen">
      <header className="sticky top-0 z-40 border-b border-zinc-200 bg-white/90 backdrop-blur dark:border-zinc-800 dark:bg-zinc-950/90">
        <div className="mx-auto flex max-w-7xl items-center justify-between px-4 py-3">
          <Link to="/" className="text-lg font-extrabold">💬 SupportDesk</Link>
          <nav className="flex items-center gap-2">
            {user && <Link to="/inbox" className={buttonClass('ghost')}>Inbox</Link>}
            <Button variant="ghost" onClick={() => setDark(!dark)} aria-label="Toggle theme">{dark ? '☀️' : '🌙'}</Button>
            {user
              ? <Button variant="secondary" onClick={async () => { await logout(); navigate('/'); }}>Logout ({user.name})</Button>
              : <><Link to="/login" className={buttonClass('ghost')}>Login</Link><Link to="/register" className={buttonClass()}>Register</Link></>}
          </nav>
        </div>
      </header>
      {children}
      <footer className="py-8 text-center text-sm text-zinc-500">SupportDesk — personal project by MD. ABDUL AZIZ SAMRAT · Laravel 13 + React 19 + Reverb</footer>
    </div>
  );
}
