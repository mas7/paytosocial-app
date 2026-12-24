# PayToSocial

Social media scheduling for freelancers, agencies and small teams: write once, publish to several
accounts, schedule on a calendar, and work across client workspaces.

**Domain**: [paytosocial.com](https://paytosocial.com)
**Status**: pre-launch, in development

---

## Plan

One subscription: **$49/month** with a 30-day free trial. It includes unlimited workspaces, social
accounts, posts and team members. Invited members are covered by the workspace owner's plan.

---

## Features

- Multi-account posts with per-platform settings, drafts, scheduling and a calendar
- Social accounts over OAuth: Facebook, Instagram, LinkedIn, Pinterest, Threads, TikTok, X and
  YouTube (Snapchat is planned, not available yet)
- Workspaces with roles (owner, admin, member, viewer) and email invitations
- Templates, publishing analytics, notifications
- In-app assistant (Google Gemini) that drafts posts for confirmation
- Public REST API with scoped API keys and signed outgoing webhooks (`docs/api/`)
- Account data export and account deletion

---

## Stack

| Part      | Technology                                                                       |
| --------- | -------------------------------------------------------------------------------- |
| Frontend  | Next.js 16 (App Router), React 19, TypeScript, CSS modules + design tokens       |
| Backend   | Laravel 13 (PHP 8.3), modular monolith in `backend/app/Modules`                  |
| Auth      | Laravel Fortify + Sanctum (session cookies for the app, API keys for the API)    |
| Billing   | Laravel Cashier (Stripe)                                                         |
| Data      | PostgreSQL; Redis for cache, sessions and queues; Horizon for workers            |
| Local dev | Docker Compose (Next.js, Laravel web/worker/scheduler, Postgres, Redis, Mailpit) |

---

## Project structure

```
backend/        Laravel API (modules, migrations, Pest tests)
src/            Next.js frontend (app/, components/ds, lib/api, proxy.ts)
tests/          Jest unit and contract tests
docs/api/       Public API documentation (OpenAPI, Postman, guides)
docs/development/  Architecture, setup, testing, contributing, Laravel conventions
```

---

## Getting started

Prerequisites: Docker, and Node.js 22 plus PHP 8.3 if you run commands on the host.

```bash
# create .env first: the settings are listed in docs/development/SETUP.md
docker compose up -d
```

- Frontend: http://localhost:3000
- API: http://localhost:8000
- Mailpit (outgoing email): http://localhost:8025

`backend-web` installs Composer dependencies, migrates and seeds the platform admin on start.
Full instructions: `docs/development/SETUP.md`.

---

## Checks

```bash
# frontend
npm run lint && npm run type-check && npm run test:ci && npm run build

# backend (in backend/)
vendor/bin/pint --test
vendor/bin/phpstan analyse --memory-limit=1G
php artisan test --parallel
```

See `docs/development/TESTING.md`.

---

## Documentation

- `CLAUDE.md` / `AGENTS.md`: guide for AI agents working in this repo
- `docs/development/`: architecture, setup, testing, contributing, Laravel conventions
- `docs/api/`: public API

---

## Support

hello@paytosocial.com

---

## Licence and history

Copyright (c) 2026 Mohamed Surour. All rights reserved. You may read this code to evaluate it, but not
use, copy or redistribute it. See [LICENSE](LICENSE).

This repository is a snapshot of a private one, so the earlier commit history is not included. AI coding
agents were used during development.
