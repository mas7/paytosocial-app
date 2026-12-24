# Laravel Backend Conventions

This is the living convention file for the Laravel modular monolith. Add,
change, or remove rules here when a review produces a durable project decision.
These rules apply to new backend work. Older code is not refactored globally;
refactor it when the current task already touches that code safely.

## Boundaries

- Controllers are thin HTTP adapters. They validate, authorize, call one
  Action or Query, and return a Resource/response. They do not contain domain
  rules, transactions, nested operation dispatch, or database composition.
- Form Requests own input validation and request-bound authorization. Share
  workspace, principal, and permission logic only when the abstraction remains
  obvious at the call site. A small amount of explicit duplication is preferred
  over a base request that hides the contract from a junior developer.
- Form Requests are the authorization boundary for HTTP Actions. Actions do not
  call `Gate` or perform request-bound authorization; non-HTTP callers must
  establish their own explicit authorization boundary before invoking an Action.
- Actions own mutations, business workflows, and transaction boundaries. They
  do not call `abort()`, inspect HTTP requests, or return JSON responses.
- Every Action class has a class-level PHPDoc that briefly explains what
  `execute` does, what state it changes, and any important side effects.
- Keep `execute` easy to scan. Move compound conditions and non-trivial
  predicates into private methods with intention-revealing names. Do not hide
  straightforward one-line checks behind unnecessary helpers.
- Start multi-step Eloquent queries with `Model::query()`, put each chained
  method on its own line, and keep terminal methods such as `firstOrFail()` on
  their own line.
- Separate logical steps with blank lines, especially row locking/fetching,
  domain mutation, persistence, and returning the result.
- Queries/readers own composed reads, filtering, sorting, pagination, joins,
  and aggregations. They return typed projections, paginators, or Resources.
- API controllers do not call `abort()` for expected request failures. Route
  constraints, middleware, Form Requests, and Queries raise the appropriate
  framework exception; `ApiExceptionRenderer` converts it to the standard API
  error envelope.
- Batch endpoints validate the outer envelope at the Form Request boundary and
  delegate each operation to the same Actions used by standalone endpoints.
  Nested operation validation must reuse the standalone payload rules.
- Resources define the public response shape. Models and database rows are not
  returned directly from API controllers.

## Query conventions

- Use Spatie Laravel Query Builder for HTTP-driven allowed filters and sorts.
- Keep the allowed filter/sort list explicit; never expose arbitrary column
  names from request input.
- Keep dedicated dashboard, calendar, and reporting Queries explicit when they
  represent a fixed read model rather than a general collection endpoint.
- Use small Eloquent scopes for predicates reused across Queries, such as
  workspace tenancy or date ranges. Keep report-specific joins and aggregates
  explicit in the owning Query; do not hide a complete report behind scopes.
- Apply workspace predicates in SQL, use stable tie-breaker ordering, paginate
  in PostgreSQL, and test for N+1 query growth.

## Publishing model

- A `Post` is the logical content item. Provider-specific delivery is not
  stored as columns on `posts`.
- A `publishing_target` represents one **channel** selected for a post (a
  Facebook Page, a LinkedIn profile or Company page, an X profile). One post may
  have many targets. A channel is reached through a login
  (`social_connections`); one login can reach several channels.
- Token resolution lives in SocialAccounts, not in Publishing. Publishing gets a
  ready-to-publish channel (`PrepareChannelForPublishing`: the channel's own
  token, or its login's, refreshed when about to expire) and asks SocialAccounts
  to re-derive a rejected per-channel token (`RederiveChannelToken`). Publishing
  code never reads connections, `channel_official` or tokens.
- Channels are re-synced with what the provider lists (`SyncConnectionChannels`:
  after a reconnect, when the pick screen opens, and daily). A listed channel is
  updated and becomes `active`; a missing one becomes `lost_access`. Sync never
  deletes or adds channels, and a listing the integration knows is incomplete
  marks nothing `lost_access`.
- Removing a channel or a login cancels the pending targets of its scheduled
  posts through Publishing's public `CancelChannelTargets`, in the same
  transaction; a scheduled post left with no targets returns to draft. Drafts
  and posts already publishing keep their targets.
- A removed login is a soft-deleted, token-free tombstone (its
  `channel_official` rows stay, without tokens, so a channel can be restored
  with its history). Only the same remote user connecting again in that
  workspace restores it; the default scope hides it from everything else.
- `publishing_targets` stores the current projection for each destination:
  status, external identifiers, current error, attempt count, and
  `last_activity_at` when useful for reads.
- `publishing_target_activities` is append-only history for lifecycle
  transitions and provider attempts. Do not store a mutable
  `last_activity_id` pointer unless a measured read-performance need justifies
  the extra write coupling.
- Target state is authoritative for provider delivery. Post state is an
  aggregate/readable summary of its targets.
- Published and actively publishing content is immutable through the normal
  post-edit endpoint. Editing published content requires a later provider-aware
  workflow with audit, capability checks, and reconciliation.
- Platform-specific options belong to the target or a typed provider-settings
  object, never to a provider-specific column on `posts`. Each platform's
  accepted settings live in `TargetSettingsRules`; unknown keys are rejected.
- Setting values with choices (a Pinterest board or section, a TikTok privacy
  level and the interactions a creator turned off, YouTube privacy, the
  Instagram post type) are checked against the channel's options list through
  SocialAccounts (`Queries/CheckChannelOptions`, the same lists and cache as
  the composer's options endpoint). Publishing never calls providers for them
  directly, and runs the check before its transaction opens, after every
  target has passed the shape rules.
- Providers download whatever URL they are given, so post media must pass
  `Media\Queries\WorkspaceMediaLocation` (this workspace's own uploads) both
  when a post is saved and again before publishing.

## Module and route conventions

- A module owns its migrations, models, Actions, Queries, policies, HTTP
  boundary, Resources, and route file.
- Module routes live in `backend/app/Modules/{Module}/routes/api.php` and are
  registered by `ModuleServiceProvider`. The root `backend/routes/api.php` is
  reserved for application-wide routes such as health checks.
- Cross-module mutations use a public Action. Cross-module reads use a public
  Query or read contract. External provider code does not query the database.
- Do not add one-interface/one-implementation repositories, generic Services,
  Managers, Helpers, command buses, or speculative abstractions.
- DRY business rules and repeated workflows, not every repeated line. Prefer
  Laravel's explicit class conventions when deduplication requires jumping
  through several files to understand one request.

## Testing and maintenance

- Write the smallest focused test that protects each non-trivial rule, then run
  the relevant feature/unit suite plus static analysis and formatting.
- Preserve workspace isolation, authorization, validation, transaction
  rollback, and provider-neutral contracts in tests.
- Prefer a small opportunistic refactor when a task touches older code that
  violates these conventions. Do not widen the task into a repository-wide
  cleanup without an explicit decision.
- This project is pre-launch: do not add legacy import, UUID-preservation,
  snapshot-reconciliation, or dual-write machinery without a separately
  approved production-migration requirement.
