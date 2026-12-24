# AGENTS.md

**AI Development Guide for PayToSocial**

> Status: pre-launch, in development (no production or staging yet)

---

## Quick Reference

**Project**: PayToSocial, a social media scheduling SaaS
**Frontend**: Next.js 16 (App Router) + TypeScript, in the repo root (`src/`)
**Backend**: Laravel 13 modular monolith on PHP 8.3, in `backend/`
**Data**: PostgreSQL (Laravel only); Redis for cache, sessions and queues (Horizon)
**Domain**: [paytosocial.com](https://paytosocial.com)

> **Backend rules:** `docs/development/LARAVEL_CONVENTIONS.md` is the living convention file.
> Read it before backend work and update it when a reviewed convention changes.
> `backend/AGENTS.md` holds the Laravel Boost guidelines.

---

## Core Concept

One plan: **$49/month** (Laravel Cashier on Stripe) with a 30-day free trial. It covers unlimited
workspaces, social accounts, posts and team members. Invited members are covered by the workspace
owner's subscription. Without an active subscription or trial, reads keep working and writes return
`402 SUBSCRIPTION_REQUIRED`; during the trial, publishing needs a verified owner email.

---

## Architecture

Laravel is the only backend: it owns the database, auth, billing, publishing, the scheduler and
queues. Next.js is a frontend only. It has no database and calls the Laravel API.

```
paytosocial/
├── backend/                     # Laravel API
│   ├── app/Modules/<Module>/    # Actions, Queries, Http, Models, Policies, routes/api.php, ...
│   ├── app/Exceptions/          # ApiExceptionRenderer (standard error envelope), DomainException
│   ├── app/Http/                # Shared middleware (request ID, workspace, machine auth), ApiResponse
│   ├── routes/                  # Application-wide routes (health) and the schedule (console.php)
│   └── tests/                   # Pest: Architecture, Concurrency, Contract, Feature, Integration, Unit
├── src/                         # Next.js frontend
│   ├── app/                     # Pages: landing, auth, dashboard, invite, legal, design-system
│   ├── components/ds/           # Design system components
│   ├── lib/api/                 # Laravel API clients (browser + server), contracts, errors
│   ├── lib/dashboard-context.ts # Server-side session/workspace/subscription for the dashboard
│   └── proxy.ts                 # Auth gate: redirects to sign-in without the Laravel session cookie
├── tests/                       # Jest: unit and contract tests
└── docs/                        # api/ (public API), development/
```

### Laravel modules (`backend/app/Modules`)

Analytics, Assistant, Billing, DeveloperPlatform, Identity, Media, Notifications, Operations,
PlatformAccess, Publishing, SocialAccounts, Templates, Webhooks, Workspaces.

- **Identity**: Fortify sign-up/sign-in, email verification, password reset, `/me`, data export and
  account deletion.
- **Workspaces**: workspaces, members (`owner`, `admin`, `member`, `viewer`), invitations.
- **Billing**: Cashier subscription, Checkout, billing portal, trial reminders;
  `Queries/SubscriptionAccess` decides whether a workspace may write or publish.
- **Publishing**: posts with one `publishing_target` per selected account; scheduler dispatch.
- **SocialAccounts**: OAuth and token refresh per platform (Facebook, Instagram, LinkedIn,
  Pinterest, Snapchat, Threads, TikTok, Twitter/X, YouTube); Snapchat publishing is unavailable.
- **DeveloperPlatform**: workspace API keys (`ptsl_live_…`, scoped) for the public `/api/v1` API.
- **Webhooks**: outgoing webhooks signed with Standard Webhooks, delivery log and redelivery.
- **Assistant**: the in-app assistant, backed by Google Gemini.
- **PlatformAccess / Operations**: internal staff roles (Spatie permissions), health and queue tools.

### Request flow

```
Browser ──apiBrowser (Sanctum cookies + CSRF)──▶ Laravel /api/v1 ──▶ Form Request ──▶ Action / Query
Server component ──apiServer (forwards session cookie)──▶ Laravel /api/v1
API client ──Authorization: Bearer ptsl_live_…──▶ Laravel /api/v1 (public API, docs/api/)
```

---

## Development Workflow

### Local stack

```bash
touch .env     # once; one env file for the whole repo
docker compose up -d     # app :3000, backend-web :8000, mailpit :8025, backend-db :5433
```

Services: `app` (`next dev`), `backend-web` (migrates and seeds the admin on start),
`backend-worker` (Horizon), `backend-scheduler`, `backend-db`, `redis`, `mailpit`.

### Frontend commands

```bash
npm run dev          # next dev (webpack); dev:turbo for Turbopack
npm run build        # production build
npm run lint         # ESLint
npm run type-check   # tsc --noEmit
npm test             # Jest (watch); test:ci for CI with coverage
```

### Backend commands (in `backend/`, PHP 8.3)

```bash
php artisan test --parallel                     # Pest; the suite needs PostgreSQL (see tests/CLAUDE.md)
vendor/bin/pint                                 # format
vendor/bin/phpstan analyse --memory-limit=1G    # static analysis (Larastan)
php artisan route:list --path=api               # inspect routes
```

---

## Important Patterns

### Backend

- Thin controllers; Form Requests validate and authorize; Actions own mutations and transactions;
  Queries own composed reads; Resources define response shapes. Details:
  `docs/development/LARAVEL_CONVENTIONS.md`.
- Module routes live in `backend/app/Modules/<Module>/routes/api.php`.
- Scope every workspace read and write in SQL by `workspace_id`.
- Errors go through `ApiExceptionRenderer`; don't call `abort()` for expected failures in API code.
- After route changes, update the route snapshot (`UPDATE_ROUTE_SNAPSHOT=1` with
  `tests/Feature/Api/RouteSnapshotTest.php`) and, for API-key routes, `docs/api/openapi.yaml`.

### Frontend

- Browser code calls Laravel with `apiBrowser` (`src/lib/api/browser.ts`); server components call it
  with `apiServer` (`src/lib/api/server.ts`). Errors arrive as `ApiError` (`status`, `code`,
  `firstFieldError()`).
- Never fetch `/api/...` on the Next server: the only Next route is the `/api/health` liveness check.
- Add every new Laravel call to `FRONTEND_CALLS` in `tests/contract/laravel-api-contract.test.ts`.
- Dashboard pages read the session, workspace and plan from `getDashboardContext()`.
- Render dates and `Date.now()` after mount (`useMounted` in
  `src/app/dashboard/calendar/CalendarClient.tsx`, or `useState(() => Date.now())`). Server UTC and
  the browser time zone differ, so rendering them on the server causes hydration errors.

---

## Design System

Tokens live in `src/styles/tokens.css` (brand blue `--brand-600`, slate ink and line scales,
semantic success/warning/danger/info colours, a 4px spacing base, General Sans and Commit Mono).
Components live in `src/components/ds` (exported from `src/components/ds/index.ts`) and use CSS
modules over these tokens; Tailwind v4 is also loaded in `src/app/globals.css`. The living gallery
is the `/design-system` page. The app is light-only; the dark-mode block in `globals.css` is
commented out.

---

## Security & Best Practices

- Never commit `.env` or real secrets; `docs/development/SETUP.md` lists the settings.
- Platform tokens and webhook secrets are encrypted in the database; never log them.
- Authorize in Form Requests and Policies; check workspace permissions, not just membership.
- Keep publishing idempotent: target state is authoritative, and published content is immutable.
- Don't skip git hooks (`--no-verify`) or force-push to `main`.

---

## Documentation Map

- `docs/development/LARAVEL_CONVENTIONS.md`: backend rules
- `docs/development/ARCHITECTURE.md`, `SETUP.md`, `TESTING.md`, `CONTRIBUTING.md`
- `docs/api/`: public API (OpenAPI, Postman, README, Quickstart, Changelog)
- `tests/CLAUDE.md`: how to run and write tests

---

## Tips for Agents

1. Write the failing test first: Pest for the backend, Jest for the frontend.
2. Before calling work done, run Pint, PHPStan and the backend suite, plus lint, type-check, Jest
   and `npm run build`.
3. Verify UI changes in the browser against the Docker stack (frontend on :3000, API on :8000).
