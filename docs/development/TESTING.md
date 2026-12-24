# Testing Guide

Two suites: Jest for the Next.js frontend and Pest for the Laravel API. A contract test ties them
together. Write the failing test first, then the code.

---

## Frontend (Jest)

### Commands

```bash
npm test                 # watch mode
npm run test:ci          # CI run with coverage (global floor in jest.config.js)
npm run test:coverage    # coverage report in coverage/
npx jest path/to/file    # one file
npx jest -t "name"       # one test by name
```

### Where tests live

- Next to the code: `src/**/*.test.ts(x)` and `src/**/__tests__/`
- `tests/unit/`: API clients, the proxy, dashboard helpers, design-system components
- `tests/contract/`: the frontend ↔ Laravel contract (below)

`jest.config.js` uses `next/jest`, jsdom and the `@/` alias. `jest.setup.js` adds jest-dom, a fetch
polyfill, a mocked `next/navigation` (`useRouter`, `usePathname`, `useSearchParams`, `redirect`), a
mocked global `fetch`, and silences `console`. Files that need Node APIs start with
`/** @jest-environment node */`.

### Patterns

- Mock the API client, not `fetch`:

  ```ts
  jest.mock('@/lib/api/browser', () => ({ apiBrowser: { get: jest.fn(), post: jest.fn() } }));
  ```

  Reject with an `ApiError` (`src/lib/api/errors.ts`) to test error states and field errors.

- Drive the UI with Testing Library and `userEvent`; query by role and accessible name.
- jsdom lacks `HTMLDialogElement.showModal` and `scrollIntoView`; stub them in the test file when
  a component uses them (see `src/app/dashboard/settings/SettingsClient.test.tsx`).
- Components that render dates after mount need `await` on the first findBy query.

### Contract tests

`tests/contract/laravel-api-contract.test.ts` checks that:

1. Every call in `FRONTEND_CALLS` exists in `tests/contract/fixtures/laravel-routes.json`.
2. Every literal `/api/v1` path in pages, components, contexts and the API client is listed in
   `FRONTEND_CALLS`.
3. No page or component imports a database or legacy backend, or fetches `/api/...` on Next.
4. `docs/api/openapi.yaml` documents every API-key route, and the billing section describes the
   one subscription.

The route fixture is a snapshot of Laravel's real routes. `backend/tests/Feature/Api/RouteSnapshotTest.php`
fails when it drifts; regenerate it after a route change:

```bash
cd backend && UPDATE_ROUTE_SNAPSHOT=1 php artisan test tests/Feature/Api/RouteSnapshotTest.php
```

---

## Backend (Pest)

### Database

The suite needs PostgreSQL; migrations use Postgres features, so the SQLite default in
`phpunit.xml` does not work. CI (`.github/workflows/backend-ci.yml`) runs against Postgres 16 and
Redis. Locally, use the compose `backend-db` (port 5433) with a separate test database:

```bash
docker compose exec backend-db createdb -U postgres paytosocial_test   # once

cd backend
DB_CONNECTION=pgsql DB_HOST=127.0.0.1 DB_PORT=5433 DB_DATABASE=paytosocial_test \
DB_USERNAME=postgres DB_PASSWORD=postgres php artisan test --parallel
```

Use PHP 8.3 (for example Herd's `php83`).

### Commands

```bash
php artisan test --parallel                  # whole suite
php artisan test --filter=DeleteAccount      # by name
php artisan test tests/Feature/Billing       # by path
vendor/bin/pint --test                       # formatting check (vendor/bin/pint to fix)
vendor/bin/phpstan analyse --memory-limit=1G # static analysis
```

### Layout (`backend/tests`)

| Directory      | Covers                                                                        |
| -------------- | ----------------------------------------------------------------------------- |
| `Architecture` | Module boundaries and social-integration boundaries                           |
| `Feature`      | HTTP behaviour per module: auth, validation, permissions, responses           |
| `Integration`  | Publishing across modules                                                     |
| `Concurrency`  | Idempotent publishing, scheduler claims, token refresh, checkout races        |
| `Contract`     | The same contract tests run against every social platform and the assistant   |
| `Unit`         | Pure classes                                                                  |
| `Support`      | Fakes: `FakeStripe`, `FakePublisher`, `FakeOAuthProvider`, `FakeAssistant`, … |

Use model factories, test workspace isolation and permissions for every endpoint, and never call a
real provider: Stripe, platforms and Gemini are faked.

---

## Before calling work done

```bash
npm run lint && npm run type-check && npm run test:ci && npm run build
cd backend && vendor/bin/pint --test && vendor/bin/phpstan analyse --memory-limit=1G && php artisan test --parallel
```

For UI changes, also check the page in a browser against the Docker stack (frontend :3000, API
:8000, Mailpit :8025).
