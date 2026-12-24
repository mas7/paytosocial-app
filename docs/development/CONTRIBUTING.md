# Contributing to PayToSocial

Read `docs/development/SETUP.md` and `docs/development/ARCHITECTURE.md` first. Backend work also
follows `docs/development/LARAVEL_CONVENTIONS.md`.

---

## Workflow

1. Branch from `main`: `feat/…`, `fix/…`, `refactor/…`, `docs/…`.
2. Write a failing test, then the change (Pest for `backend/`, Jest for `src/`).
3. Run the checks below.
4. Commit with a Conventional Commit message and open a pull request.

Never force-push to `main`, never skip hooks with `--no-verify`, and never commit `.env` or
secrets.

---

## Checks

```bash
# frontend
npm run lint
npm run type-check
npm run test:ci
npm run build
npm run format:check          # Prettier (npm run format to fix)

# backend (in backend/)
vendor/bin/pint --test        # vendor/bin/pint to fix
vendor/bin/phpstan analyse --memory-limit=1G
php artisan test --parallel   # needs PostgreSQL, see TESTING.md
```

For UI changes, check the page in a browser against the Docker stack.

---

## Coding standards

### Backend

- Thin controllers; Form Requests for validation and authorization; Actions for mutations;
  Queries for composed reads; Resources for responses (`LARAVEL_CONVENTIONS.md`).
- Code lives in its module (`backend/app/Modules/<Module>`), including its routes and migrations.
- Scope workspace data by `workspace_id` in SQL and test cross-workspace access.
- New or changed `/api/v1` routes: update the route snapshot
  (`UPDATE_ROUTE_SNAPSHOT=1`, see TESTING.md); API-key routes also go in `docs/api/openapi.yaml`.

### Frontend

- TypeScript strict mode. Call Laravel only through `apiBrowser` / `apiServer` (`src/lib/api`)
  and add new calls to `FRONTEND_CALLS` in `tests/contract/laravel-api-contract.test.ts`.
- Build UI from `src/components/ds` and the tokens in `src/styles/tokens.css`; light mode only.
- Render dates and times after mount to avoid hydration mismatches.
- Prettier settings are in `.prettierrc.json` (single quotes, 100 columns, sorted imports).

---

## Commits

Conventional Commits: `<type>(<scope>): <subject>`, imperative mood, no trailing period.

| Type       | Use for                           |
| ---------- | --------------------------------- |
| `feat`     | New behaviour                     |
| `fix`      | Bug fix                           |
| `refactor` | Code change without new behaviour |
| `test`     | Tests only                        |
| `docs`     | Documentation only                |
| `build`    | Build, dependencies, Docker       |
| `ci`       | CI workflows                      |
| `chore`    | Maintenance                       |

Examples: `feat(publishing): retry failed targets only`, `fix(billing): show the owner's trial end`.

---

## Pull requests

- One focused purpose per PR; keep refactors separate from features.
- The description says what changed, why, and how it was tested (commands run, browser check).
- All checks above pass; new behaviour has tests.
- Update the docs that describe what you changed (`docs/api/` for the public API,
  `LARAVEL_CONVENTIONS.md` for a new backend convention).

---

## License

Proprietary. All rights reserved by PayToSocial.
