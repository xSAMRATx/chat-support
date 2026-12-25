# SupportDesk — Real-Time Chat / Support

Personal project: support tickets with live chat. Customers open tickets, agents
claim and reply in real time, admins watch SLA and workload stats.

## Stack

- Laravel 13 API (raw, no starter kit) + Sanctum
- React 19 + TypeScript + Vite + React Router + TanStack Query
- Tailwind CSS 4, dark/light mode, reusable UI components (shared pattern with SamMart/TeamDesk)
- Laravel Reverb websockets (private channel per conversation) + 3s polling fallback — no paid service needed

## Features

- Auth: customer self-register; agent/admin accounts seeded or created by an admin; login/register/message rate limits
- Tickets/conversations: subject, category, priority, status (open/pending/resolved/closed), search + filter + cursor pagination (inbox and chat history, load-older); UI options come from `GET /api/meta` (config/enums are the single source)
- Real-time: message / typing / read / status broadcasts over Reverb (private channel per conversation, staff-only channel for internal notes, staff inbox channel for new tickets; channel auth accepts the Sanctum token); polling fallback when Reverb is off, slower while Reverb is connected
- Typing indicator, agent presence (heartbeat), read receipts (Sent ✓ / Read ✓✓)
- Safe attachments: private disk, type + 5MB validation, authorized download only
- Internal notes (staff-only, never shown to customers), canned replies with one-click insert
- Claim (cannot steal another agent's ticket) / assign / unassign, SLA deadlines from `config/support.php` (single source), breach flags
- Admin stats: status/priority counts, unassigned, SLA breached, avg first response, agents online
- Queued email on new ticket and on agent reply

## Run locally (PHP 8.3+)

```bash
composer install
cp .env.example .env
php artisan key:generate
php artisan migrate:fresh --seed
npm install
npm run build
php artisan serve
# queue worker for emails (optional locally, mailer=log by default)
php artisan queue:work
```

Demo accounts (password: `password`):

| Role | Email |
|---|---|
| Admin | admin@supportdesk.test |
| Agent | agent@supportdesk.test |
| Agent 2 | agent2@supportdesk.test |
| Customer | customer@supportdesk.test |

## Real-time with Reverb (optional)

```bash
# .env: BROADCAST_CONNECTION=reverb and fill REVERB_* + VITE_REVERB_* (any local values)
php artisan reverb:start
npm run build   # rebuild so VITE_REVERB_* is picked up
```

Without Reverb the UI polls every 3 seconds, so chat still feels live.

## Tests

```bash
php artisan test
npm run typecheck
npm run build
```

## CI/CD + live demo

Workflow files are prepared in `docs/github-actions/` (copy to `.github/workflows/`
to activate). Free demo deploy prep: `Dockerfile`, `render.yaml`, `docs/DEPLOYMENT.md`
(Render free Docker + Neon free Postgres; polling mode, no websocket server needed).
