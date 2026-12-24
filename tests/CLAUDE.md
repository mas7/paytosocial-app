# CLAUDE.md - Testing Guide

Full guide: `docs/development/TESTING.md`. This is the short version for agents.

## Frontend (Jest)

- Locations: colocated `src/**/*.test.ts(x)` and `src/**/__tests__/`; `tests/unit/` (API clients,
  proxy, dashboard helpers, design system); `tests/contract/` (frontend ↔ Laravel contract).
- Run: `npx jest <path>` while working, `npm run test:ci` before finishing.
- `jest.setup.js` mocks `next/navigation` and global `fetch` and silences `console`.
- Mock `@/lib/api/browser` (or `@/lib/api/server`), never the network; reject with `ApiError`
  to cover error states.
- Stub `HTMLDialogElement.prototype.showModal` / `close` and `scrollIntoView` when a component
  uses them (jsdom lacks them).
- Every new Laravel call goes in `FRONTEND_CALLS` in `tests/contract/laravel-api-contract.test.ts`.
  The route fixture `tests/contract/fixtures/laravel-routes.json` is regenerated from Laravel with
  `UPDATE_ROUTE_SNAPSHOT=1 php artisan test tests/Feature/Api/RouteSnapshotTest.php` (in `backend/`).

## Backend (Pest, in `backend/`)

- PHP 8.3 (Herd: `~/Library/Application Support/Herd/bin/php83`).
- PostgreSQL only. Use the compose `backend-db` on port 5433 with a `paytosocial_test` database
  (create it once with `docker compose exec backend-db createdb -U postgres paytosocial_test`):

  ```bash
  DB_CONNECTION=pgsql DB_HOST=127.0.0.1 DB_PORT=5433 DB_DATABASE=paytosocial_test \
  DB_USERNAME=postgres DB_PASSWORD=postgres php artisan test --parallel
  ```

- Narrow runs: `php artisan test --filter=<name>` or a path.
- Then `vendor/bin/pint --test` and `vendor/bin/phpstan analyse --memory-limit=1G`.
- Fakes live in `backend/tests/Support` (`FakeStripe`, `FakePublisher`, `FakeOAuthProvider`,
  `FakeAssistant`); never call a real provider.

## Rules

- Write the failing test first and watch it fail for the right reason.
- Test behaviour through the public surface: HTTP for Laravel, rendered UI for React.
- Cover workspace isolation and permissions for every new endpoint.
