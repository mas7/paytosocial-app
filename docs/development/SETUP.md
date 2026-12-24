# Local Development Setup

The whole stack runs in Docker Compose: the Next.js frontend, the Laravel API with its worker and
scheduler, PostgreSQL, Redis and Mailpit. One root `.env` configures everything.

---

## Prerequisites

- Docker (Docker Desktop or OrbStack)
- Optional, for running commands on the host: Node.js 22 and PHP 8.3 with Composer

---

## Quick start

```bash
git clone <repo-url> paytosocial
cd paytosocial
touch .env
```

Fill in at least:

- `APP_KEY`: `echo "base64:$(openssl rand -base64 32)"`
- `PLATFORM_ADMIN_PASSWORD`: 12+ characters; the internal super admin is seeded on start

Then:

```bash
docker compose up -d
```

| Service             | What it runs                                                     | URL / port            |
| ------------------- | ---------------------------------------------------------------- | --------------------- |
| `app`               | `next dev` with the repo bind-mounted (hot reload)               | http://localhost:3000 |
| `backend-web`       | Laravel API; installs Composer deps, migrates and seeds on start | http://localhost:8000 |
| `backend-worker`    | Horizon queue worker                                             |                       |
| `backend-scheduler` | `php artisan schedule:work`                                      |                       |
| `backend-db`        | PostgreSQL 16                                                    | localhost:5433        |
| `redis`             | Cache, sessions and queues (internal only)                       |                       |
| `mailpit`           | Catches every email the API sends                                | http://localhost:8025 |

The frontend waits until `backend-web` is healthy (`/up`).

---

## Accounts for local testing

- Sign up at http://localhost:3000/auth/sign-up. A new user gets a "My Workspace" workspace and a
  30-day trial. The verification email arrives in Mailpit; publishing needs a verified email.
- The seeded platform admin (`PLATFORM_ADMIN_EMAIL`) is an internal staff account: it has no
  workspace and no trial. Use it for the staff pages (Platform users, Operations), not for
  publishing.

---

## Environment variables

`.env.example` is not in this public copy, so create `.env` yourself. The settings, by group:

- **Frontend**: `NEXT_PUBLIC_APP_URL`, `NEXT_PUBLIC_API_URL` (the API as the browser reaches it),
  `API_URL` (as server-rendered pages reach it; compose sets `http://backend-web:8000`),
  `LARAVEL_SESSION_COOKIE`.
- **Laravel**: `APP_*`, `FRONTEND_URL`, `SANCTUM_STATEFUL_DOMAINS`, `SESSION_DOMAIN`,
  `MACHINE_SECRET`, `PLATFORM_ADMIN_*`, mail and media settings. Database, Redis and mail hosts
  are set by `compose.yaml`.
- **Stripe**: `STRIPE_KEY`, `STRIPE_SECRET`, `STRIPE_PRICE_ID` (the $49/month price),
  `STRIPE_WEBHOOK_SECRET`.
- **Email and AI**: `RESEND_API_KEY`, `GOOGLE_GENERATIVE_AI_API_KEY` (the assistant reports itself
  unavailable without it).
- **Social platforms**: client IDs and secrets per platform.
- **Monitoring**: optional `NEXT_PUBLIC_AXIOM_*`.

### Stripe locally

```bash
stripe listen --forward-to localhost:8000/stripe/webhook
```

Put the printed `whsec_…` value in `STRIPE_WEBHOOK_SECRET`. Laravel refuses Stripe events while it
is empty.

### Social platform OAuth

Register each platform's callback as
`{APP_URL}/api/v1/social-accounts/oauth/{platform}/callback` (for example
`http://localhost:8000/api/v1/social-accounts/oauth/linkedin/callback`). `backend/config/services.php`
reads the client credentials and allows overriding each redirect with `<PLATFORM>_REDIRECT_URI`.

---

## Running commands

Inside the containers:

```bash
docker compose exec backend-web php artisan migrate
docker compose exec backend-web php artisan route:list --path=api
docker compose exec app npm run lint
docker compose logs -f backend-worker
```

On the host (frontend):

```bash
npm install
npm run dev          # or dev:turbo
npm run build
```

On the host (backend, PHP 8.3):

```bash
cd backend
composer install
vendor/bin/pint
vendor/bin/phpstan analyse --memory-limit=1G
```

Running the backend tests needs PostgreSQL; see `docs/development/TESTING.md`.

---

## Troubleshooting

- **Signed in but bounced back to sign-in**: the browser must reach the API on the domain set in
  `SESSION_DOMAIN`/`SANCTUM_STATEFUL_DOMAINS` (both `localhost` locally). Use `localhost`, not
  `127.0.0.1`, for both apps.
- **419 on a form**: the CSRF cookie expired; `apiBrowser` retries once, so a repeat means the
  session cookie is not being sent (see above).
- **Hydration mismatch**: something rendered a date or `Date.now()` on the server. Render it after
  mount (see `CLAUDE.md`, Frontend patterns).
- **No emails**: open Mailpit at http://localhost:8025.
- **Queued work not running**: check `docker compose logs backend-worker` and the staff Operations
  page.
