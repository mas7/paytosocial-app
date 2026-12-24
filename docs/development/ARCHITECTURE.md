# PayToSocial Architecture

PayToSocial is a Next.js frontend in front of a Laravel API. Laravel is the only backend: it owns
the PostgreSQL database, authentication, billing, publishing, the scheduler and the queues.
Next.js renders pages and calls the API; it has no database or provider secrets of its own.

Backend rules live in `docs/development/LARAVEL_CONVENTIONS.md`; this file describes the shape of
the system.

---

## Topology

```
Browser ── pages ──────────────────────▶ Next.js (src/) ── apiServer ──┐
Browser ── apiBrowser (Sanctum cookies + CSRF) ────────────────────────┤
API client ── Authorization: Bearer ptsl_live_… ───────────────────────┤
Stripe ── /stripe/webhook (Cashier) ───────────────────────────────────┤
                                                                       ▼
                                              Laravel web (backend/): /api/v1, Fortify
                                                │                 │
                                     PostgreSQL ┘                 └ Redis (cache, sessions, queues)
                                                                         │
                                              Horizon workers + one scheduler (backend/)
```

Local development runs all of this in `compose.yaml`: `app` (Next.js), `backend-web`,
`backend-worker` (Horizon), `backend-scheduler` (`schedule:work`), `backend-db` (Postgres),
`redis` and `mailpit`. The root `Dockerfile` builds the frontend image; `backend/Dockerfile`
builds the Laravel image.

---

## Backend (`backend/`)

### Modules

Each module in `backend/app/Modules/<Module>` owns its models, migrations, Actions, Queries,
Policies, HTTP layer (controllers, Form Requests, Resources) and `routes/api.php`.
`ModuleServiceProvider` registers the module routes.

| Module            | Owns                                                                                  |
| ----------------- | ------------------------------------------------------------------------------------- |
| Identity          | Users, Fortify auth, `/me`, preferences, data export, account deletion                |
| Workspaces        | Workspaces, members and roles, invitations, ownership transfer                        |
| Billing           | Cashier subscription, Checkout, billing portal, trial reminders, `SubscriptionAccess` |
| Publishing        | Posts, publishing targets and their activity history, scheduling, batch operations    |
| SocialAccounts    | OAuth connect/reconnect, token refresh, per-platform integrations                     |
| Media             | Workspace media uploads and the allowed-location check for post media                 |
| Templates         | Post templates                                                                        |
| Analytics         | Workspace and per-post analytics, publish outcomes                                    |
| Notifications     | In-app and email notifications                                                        |
| Webhooks          | Outgoing webhooks (Standard Webhooks signing), deliveries, redelivery                 |
| DeveloperPlatform | Workspace API keys and scopes for the public API                                      |
| Assistant         | The in-app assistant (Google Gemini), conversations, post proposals                   |
| PlatformAccess    | Internal staff roles and permissions                                                  |
| Operations        | Staff health checks, queue backlog, failed jobs, running scheduled tasks              |

Cross-module writes go through a public Action and cross-module reads through a public Query.
`backend/tests/Architecture` enforces the module boundaries.

### Shared application layer

- `app/Exceptions/ApiExceptionRenderer.php`: turns every exception on `api/*` into the standard
  envelope `{ "error": { "type", "message", "code", "request_id", "details"? } }`. Unexpected
  errors never expose their message. Batch results reuse the same description.
- `app/Exceptions/DomainException.php`: expected business failures with a type, code and status.
- `app/Http/Middleware`: `AssignRequestId` (`X-Request-ID` on every response), `ResolveWorkspace`,
  `AuthenticateMachine`.
- `app/Http/Responses/ApiResponse.php`: JSON responses with the request ID.

### Principals

| Principal      | How it authenticates                                                                                    | Used by                    |
| -------------- | ------------------------------------------------------------------------------------------------------- | -------------------------- |
| Dashboard user | Fortify login; Sanctum stateful session cookie + CSRF                                                   | The Next.js app            |
| API key        | `Authorization: Bearer ptsl_live_…` (SHA-256 stored, scopes, optional expiry and IP allow-list)         | Public `/api/v1` routes    |
| Staff          | A user with an internal role (`super_admin`, `support`, `operations`, `finance`) via Spatie permissions | `/api/v1/admin/*`          |
| Machine        | HMAC-signed requests (`AuthenticateMachine`, `MACHINE_SECRET`); no route uses it today                  | Reserved for service calls |

A request carrying both an API key and a session cookie is rejected.

### Workspaces and permissions

Every workspace row is scoped by `workspace_id` in SQL. Members have one role: `owner`, `admin`,
`member` or `viewer`. Each role maps to `WorkspacePermission` values (create/edit/delete posts,
connect accounts, invite/remove members, change roles, manage billing, edit settings, delete or
transfer the workspace). Form Requests and Policies check permissions, not just membership.

### Subscription access

`Billing/Queries/SubscriptionAccess` decides what a workspace may do based on its owner's plan:

- Active subscription or trial: full access.
- No active plan: reads work, writes return `402 SUBSCRIPTION_REQUIRED`.
- Trial with an unverified owner email: publishing returns `EMAIL_VERIFICATION_REQUIRED`.

The same rule backs the dashboard plan endpoint (`GET /workspaces/{w}/plan`) and the publishing
checks before any provider call.

### Publishing pipeline

1. A post has one `publishing_target` per selected social account; targets carry their own status,
   external ID/URL, error and attempt count. `publishing_target_activities` is the append-only
   history. Post status summarises its targets (`partially_published`, …).
2. `publishing:dispatch-due-posts` (every minute) claims scheduled posts that are due and queues a
   `PublishTargetJob` for each target. "Publish now" (`StartPublishing`) queues the same jobs.
3. The job calls the platform's `SocialPublisher`. While a platform is still processing,
   `ConfirmPublishingTargetJob` asks it again after a delay; after the last check, or when the
   outcome is unknown, a person resolves the target in the dashboard ("It went live / It didn't").
4. `publishing:flag-stalled-targets` (every five minutes) flags targets stuck in publishing.

Published and publishing content is immutable through the normal edit endpoint.

### Social accounts

OAuth attempts are stored with a hashed state, a PKCE verifier and an expiry, and are used once.
Only the browser that started an attempt can finish it: starting sets a ten-minute cookie
(`OAuthBrowserCookie`) and the callback refuses anyone without it. So each redirect URI must be on
the API host the dashboard calls, or on one that shares `SESSION_DOMAIN`.
Tokens and webhook secrets are encrypted at rest. `social-accounts:dispatch-token-refreshes`
(every 15 minutes) queues `RefreshSocialAccountTokenJob` for expiring tokens; an account that
can't refresh becomes `reconnect required` and fires `account.reconnect_required`. Integrations
live in `SocialAccounts/Integrations/<Platform>` behind the `SocialOAuthProvider`,
`RefreshesSocialTokens` and `SocialPublisher` contracts; `backend/tests/Contract/SocialPlatforms`
runs the same contract tests against every platform. Snapchat is registered but cannot publish.

### Scheduler

`backend/routes/console.php` registers the scheduled work: due posts, stalled targets, token
refreshes, trial reminders (hourly), webhook-delivery pruning (daily) and an operations heartbeat.
Every task runs `onOneServer()`.

---

## Frontend (`src/`)

- `src/proxy.ts`: lets public pages and `/api/health` through; any other path without the Laravel
  session cookie (`LARAVEL_SESSION_COOKIE`) is redirected to `/auth/sign-in?callbackUrl=…`. The
  API still validates the session on every request.
- `src/lib/api/browser.ts` (`apiBrowser`): calls `NEXT_PUBLIC_API_URL` with credentials, fetches
  the CSRF cookie before mutations, retries once on 419, and has `upload()` with progress.
- `src/lib/api/server.ts` (`apiServer`, `getCurrentUser`): server-side calls to `API_URL`,
  forwarding only the session/XSRF cookies, the request ID and the frontend origin.
- `src/lib/api/errors.ts` (`ApiError`): status, code, field errors.
- `src/lib/dashboard-context.ts`: reads `/me`, the workspaces and the subscription for dashboard
  layouts.
- `src/lib/auth-client.ts`: sign-in, sign-up, sign-out, password change and reset over Fortify.
- `src/app/dashboard/*`: posts, composer, calendar, accounts, templates, analytics, billing,
  integrations, team, settings, staff pages.
- `src/components/ds`: the design system; tokens in `src/styles/tokens.css`.

`tests/contract/laravel-api-contract.test.ts` proves every frontend call exists in Laravel's
route snapshot (`tests/contract/fixtures/laravel-routes.json`, checked against the real routes by
`backend/tests/Feature/Api/RouteSnapshotTest.php`) and that no page reaches a database or legacy
backend.

---

## Public API

API-key routes under `/api/v1` (posts, batch, media, accounts, analytics, webhooks) are documented
in `docs/api/` (OpenAPI 2.0.0, Postman, README, Quickstart, Changelog). The contract test also
checks that the OpenAPI file documents every API-key route.
