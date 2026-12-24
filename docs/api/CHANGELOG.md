# PayToSocial API Changelog

All notable changes to the PayToSocial API will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.0.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

---

## [Unreleased]

Posts now go to **channels** instead of social accounts. A channel is one destination: a
Facebook Page, a LinkedIn profile or Company page, an Instagram business account, a YouTube
channel, an X, Threads, TikTok or Pinterest profile. One login can reach several channels, and
each is added on its own in the dashboard. These are breaking changes; the API is pre-launch.

### Added

- `POST /v1/posts/{post}/publish` takes an optional `target_ids`: retry only those failed
  targets and leave the post's other targets as they are.
- `GET /v1/channels` (`accounts:read`): the workspace's channels with `kind`, `name`, `handle`,
  `avatar_url`, `status`, `health_status`, `token_expires_at`, `last_post_at` and the login they
  are reached through (`connection`). Removed channels are not listed. Tokens are never returned.
- Pinterest `board_section_id` target setting: pin into a section of the chosen board.
- Instagram `post_type` target setting (`InstagramSettings`): `post` (default), `reel` (exactly
  one video) or `story` (exactly one image or video, published without a caption). It works the
  same for accounts reached through a Facebook Page and accounts connected with Instagram Login
  (`connection.provider: instagram_login`).
- `GET /v1/channels`: each channel has `scheduled_posts` (scheduled posts still to go to it), and
  `data.unhealthy_scheduled_posts` gives `{ needs_reconnect, lost_access }`: the scheduled posts
  going to channels that must be reconnected, or that PayToSocial has lost access to.
- Target error codes `CHANNEL_NEEDS_RECONNECT` (the channel or its login must be reconnected)
  and `CHANNEL_LOST_ACCESS` (PayToSocial no longer has access to the channel). A target whose
  channel is in either state fails with that code without the platform being called.
- The `post.failed` webhook payload has `error_code`, the target's error code (string or null).
  `post.publishing` and `post.published` are unchanged.

### Changed

- Post targets take `channel_id` instead of the social account ID
  (`targets: [{ "channel_id": "…" }]`), and targets in responses carry `channel_id`. The old
  account key is rejected with `422`; a removed channel or one from another workspace gives
  `404`.
- `GET /v1/posts` filters by channel with `filter[channel_id]`, replacing the account filter.
- Pinterest `board_id` is required, and must be one of the account's boards; a board it does
  not have gives `422` on `targets.{i}.platform_settings.board_id`. A Pinterest target without a
  board is no longer pinned to the account's first board. `board_section_id` must be a section
  of that board.
- TikTok `privacy_level` is checked against the creator's current options, read from TikTok on
  every save; `disable_comment`, `disable_duet` and `disable_stitch` cannot be `false` when the
  creator has turned that interaction off (`422`).
- Saving a post (`POST /v1/posts`, `PUT`/`PATCH /v1/posts/{post}`, `POST /v1/batch`) whose
  target options must be checked (a Pinterest board, a TikTok privacy level) with a channel that
  must be reconnected, or that PayToSocial has lost access to, gives `409
  CHANNEL_NEEDS_RECONNECT` / `409 CHANNEL_LOST_ACCESS` instead of `ACCOUNT_DISCONNECTED`, and
  nothing is saved.
- A target whose channel lost access, or whose channel or login must be reconnected, now fails
  with `CHANNEL_LOST_ACCESS` / `CHANNEL_NEEDS_RECONNECT` instead of `ACCOUNT_DISCONNECTED`.
  `ACCOUNT_DISCONNECTED` is kept for a channel removed while its post was publishing.
- Removing a channel in the dashboard takes it off its scheduled posts (a post left with no
  channel goes back to draft); drafts keep it. Removing a login does the same for every channel
  it reaches. Both send `account.disconnected` per channel.
- `POST /v1/posts`, `PUT`/`PATCH /v1/posts/{post}` and `POST /v1/batch` allow 60 requests a
  minute per API key (`429 RATE_LIMIT_EXCEEDED`, `Retry-After`). The option checks with
  Pinterest and TikTok also have a per-workspace budget; past it, saving a post that needs one
  gives `429`.
- `GET /v1/channels`: for logins whose short-lived access token is refreshed automatically (a
  valid refresh token), `token_expires_at` is the refresh token's expiry (null when it has
  none), and `health_status` follows it, so these channels no longer read `needs_attention`
  while their access token is about to be renewed.
- The `account.connected`, `account.disconnected` and `account.reconnect_required` webhook
  payloads are `{ workspace_id, channel_id, platform, name, handle }` and are sent per channel:
  `account.connected` when a channel is added, `account.disconnected` when it is removed, and
  `account.reconnect_required` once for each channel of a login that must be reconnected. The
  event names and the `accounts:read` scope are unchanged.

### Removed

- `GET /v1/accounts` (replaced by `GET /v1/channels`).
- The Facebook `page_id` target setting: each Page is its own channel.

---

## [2.0.0] - 2026-10-13

The API now runs on the Laravel backend. Paths stay under `/api/v1`, but request and response
shapes changed, so this is a major release. The API is served from the API host (for example
`https://api.paytosocial.com/api/v1`; `http://localhost:8000/api/v1` locally).

### Added

- **Multi-account posts.** A post has `targets` (1–50 accounts), each with its own
  `platform_settings`, status, external ID/URL, error and attempt count. Post status now
  summarises the targets: `publishing`, `published`, `partially_published` or `failed`.
- **Per-platform settings**, validated per target: TikTok `privacy_level` (required) and
  interaction toggles, YouTube `privacy`, Pinterest `board_id`, Facebook `page_id`.
- `POST /v1/posts/{post}/publish`: publish now (`202`); retries failed targets and never resends
  published ones.
- `PATCH /v1/posts/{post}` alongside `PUT`.
- `POST /v1/batch`: up to 100 create/update/delete operations with per-operation results.
  A failed operation carries the same error a single request would.
- **Webhooks**: `GET|POST /v1/webhooks`, `PUT|PATCH|DELETE /v1/webhooks/{webhook}`,
  `GET /v1/webhooks/{webhook}/deliveries` and
  `POST /v1/webhooks/{webhook}/deliveries/{delivery}/redeliver`. Requests are signed with
  [Standard Webhooks](https://www.standardwebhooks.com/) v1 (`webhook-id`,
  `webhook-timestamp`, `webhook-signature`, `whsec_` secrets) and retried over about a day.
- **Analytics**: `GET /v1/workspaces/{workspace}/analytics` (counts, per-platform success,
  daily timeline) and `GET /v1/posts/{post}/analytics`. Engagement metrics are `null` until
  they are collected.
- `X-Request-ID` header on every response.
- **Subscription billing** (dashboard session only): `GET /v1/billing/subscription`,
  `POST /v1/billing/checkout`, `POST /v1/billing/portal`.

### Changed

- **Pricing**: one $49/month subscription with a 30-day free trial. Without an active
  subscription or trial, reads keep working and writes return `402 SUBSCRIPTION_REQUIRED`.
  During the trial, publishing needs a verified owner email (`403 EMAIL_VERIFICATION_REQUIRED`).
- **Create post**: the single social account ID is replaced by `targets[]`. `media_urls` must be URLs
  uploaded to the workspace with `POST /v1/media`. `scheduled_for` must be at least five
  minutes ahead (`422 SCHEDULE_TOO_SOON`).
- **List posts**: page/limit pagination (`limit` 1–100, default 20) with
  `filter[status]`, a social account filter (now `filter[channel_id]`), `filter[from]`,
  `filter[to]` and `sort`.
- **Error envelope**: `{ "error": { "type", "message", "code", "request_id", "details"? } }`.
  New types include `conflict_error`, `domain_error`, `not_found_error`, `billing_error` and
  `authorization_error`; `doc_url` was removed.
- **Webhook event** `account.reconnect_required` replaces `account.token_expiring`.
- `GET /v1/accounts` returns `data.accounts` with `health_status`
  (`healthy`, `needs_attention`, `disconnected`).

### Removed

- `GET /v1/platforms` and `POST /v1/accounts/connect`. Accounts are connected in the
  dashboard.
- `X-RateLimit-*` headers and tiered request quotas; there is no per-key quota today.
- All per-post charges and their billing endpoints (see the retired 1.0.0 entry below).
- Test keys (`ptsl_test_`). Every key is a `ptsl_live_` key acting on real accounts, and API
  key responses no longer include `environment`.

---

## [1.0.0] - 2026-01-07 — retired at the 2.0.0 subscription cutover

> **Retired history.** This entry describes the original Next.js API and its per-post billing
> model, both retired on 2026-10-13 with 2.0.0. It is kept for reference, with retired items
> marked; nothing in it describes the current API or pricing.

### Added - Initial Public Release

#### Core Endpoints

- `POST /v1/posts` - Create posts (draft or scheduled)
- `GET /v1/posts` - List posts with pagination and filtering
- `GET /v1/posts/:id` - Get a specific post by ID
- `PUT /v1/posts/:id` - Update post content, media, or schedule
- `DELETE /v1/posts/:id` - Delete draft/scheduled posts
- `GET /v1/accounts` - List connected social media accounts
- `POST /v1/media` - Upload images and videos

#### Authentication & Security

- API key authentication (Bearer tokens)
- Granular API scopes (posts:read, posts:write, media:write, etc.)
- Rate limiting with tier-based quotas
- Request ID tracking for debugging
- Secure token storage and handling

#### Features

- **9 Platform Support**: Twitter, LinkedIn, Facebook, Instagram, Threads, YouTube, Pinterest, TikTok, Snapchat
- **Pay-per-post billing** (retired): $0.75 per post (no monthly fees)
- **Atomic transactions** (retired): Payment + publish in single operation
- **Media uploads**: Support for images (.jpg, .png, .gif, .webp) and videos (.mp4, .mov, .avi, .webm, .mkv)
- **Scheduling**: Schedule posts for future publishing
- **Pagination**: Efficient list endpoints with cursor-based pagination
- **Error handling**: Consistent error format with detailed messages
- **Rate limit headers** (retired): X-RateLimit-\* headers in every response

#### Documentation

- OpenAPI 3.1 specification
- Comprehensive API reference
- Quickstart guide
- Code examples (cURL, Node.js, Python)

### Rate Limits (retired)

- Free: 10 requests/minute
- Starter: 60 requests/minute
- Pro: 300 requests/minute
- Enterprise: 1000 requests/minute

---

## Versioning Policy

### Version Format

PayToSocial API uses semantic versioning: `MAJOR.MINOR.PATCH`

- **MAJOR**: Breaking changes (e.g., removing endpoints, changing response format)
- **MINOR**: New features (backwards-compatible)
- **PATCH**: Bug fixes (backwards-compatible)

### API Versioning

All API endpoints are versioned in the URL path:

```
https://api.paytosocial.com/api/v1/posts
                                ^^
```

### Backwards Compatibility

Within a documentation version we only make additive changes:

- ✅ Adding new endpoints
- ✅ Adding new optional fields to requests
- ✅ Adding new fields to responses
- ❌ Removing endpoints
- ❌ Removing fields from responses
- ❌ Changing field types
- ❌ Making optional fields required

Breaking changes get a new major version in this changelog.

---

## Support

For questions about changes or migration help, email **support@paytosocial.com**.

---

Last Updated: October 13, 2026
