import Echo from 'laravel-echo';
import Pusher from 'pusher-js';

// Real-time is optional: only connect when Reverb is configured.
// The inbox also polls every 3s, so the app works fully without websockets.
let echo: Echo<'reverb'> | null = null;
let echoToken = '';
export function getEcho(): Echo<'reverb'> | null {
  const key = import.meta.env.VITE_REVERB_APP_KEY as string | undefined;
  if (!key) return null;
  const token = localStorage.getItem('supportdesk_token') ?? '';
  if (echo && token !== echoToken) { echo.disconnect(); echo = null; }
  if (!echo) {
    echoToken = token;
    (window as unknown as { Pusher: typeof Pusher }).Pusher = Pusher;
    echo = new Echo({
      broadcaster: 'reverb',
      key,
      wsHost: import.meta.env.VITE_REVERB_HOST ?? '127.0.0.1',
      wsPort: Number(import.meta.env.VITE_REVERB_PORT ?? 8080),
      wssPort: Number(import.meta.env.VITE_REVERB_PORT ?? 8080),
      forceTLS: (import.meta.env.VITE_REVERB_SCHEME ?? 'http') === 'https',
      enabledTransports: ['ws', 'wss'],
      authEndpoint: '/broadcasting/auth',
      auth: { headers: { Authorization: `Bearer ${token}` } },
    });
  }
  return echo;
}
