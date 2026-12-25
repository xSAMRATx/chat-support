# SupportDesk free live demo deployment

Same free pattern as SamMart/TeamDesk: Render free Docker web service + Neon free Postgres.
Free Render services sleep when idle, so the first request can be slow.
The demo runs in polling mode (no separate Reverb websocket process needed on free tier).

1. Create a free Neon Postgres database and copy its connection URL.
2. Create a Render web service from this repo (Docker runtime, `render.yaml` is included).
3. Set env vars: `APP_KEY` (generate with `php artisan key:generate --show`),
   `APP_URL` (the Render URL), `DB_URL` (Neon URL).
4. First deploy only: `SEED_DEMO=true` so demo accounts/tickets are created,
   then set it back to `false`.
5. Optional real-time: run Reverb on a host that allows a long-running websocket
   process, set `BROADCAST_CONNECTION=reverb` + `REVERB_*` / `VITE_REVERB_*`, rebuild.
   Without it, the 3-second polling fallback keeps chat live.
6. CI/CD: copy `docs/github-actions/ci.yml` and `deploy.yml` into
   `.github/workflows/`, commit and push. Add the Render deploy hook URL as
   GitHub secret `RENDER_DEPLOY_HOOK_URL` for auto-deploy after green CI.
