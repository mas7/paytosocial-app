# PayToSocial API Documentation

**Version**: 2.0.0
**Base URL**: `https://api.paytosocial.com/api/v1` (local or self-hosted: `http://localhost:8000/api/v1`)
**Reference**: [`openapi.yaml`](./openapi.yaml) · [Postman collection](./postman-collection.json) · [Quickstart](./QUICKSTART.md) · [Changelog](./CHANGELOG.md)

---

## Overview

The PayToSocial API lets your code create, schedule and publish posts to the channels
connected to a workspace, upload media, receive signed webhooks, and read publishing analytics.

A **channel** is one destination: a Facebook Page, a LinkedIn profile or Company page, an
Instagram business account, a YouTube channel, an X, Threads, TikTok or Pinterest profile. One
login can reach several channels (a Facebook login reaches every Page it manages), and each is
added on its own in the dashboard. One post can go to many channels at once: each channel is a
**target** with its own status, platform settings and result.

**Publishing platforms**: X (Twitter), LinkedIn, Facebook, Instagram, Threads, YouTube,
Pinterest and TikTok. Publishing to Snapchat is not available yet.

**Plan**: one subscription, **$49/month**, with a **30-day free trial**. Every API feature is
included. See [Billing](#billing).

---

## Quick Start

### 1. Get an API key

1. Sign in at [paytosocial.com](https://paytosocial.com) and add at least one channel in
   **Dashboard → Accounts**.
2. Open **Dashboard → Integrations → API keys** (workspace owners and admins).
3. Click **Create API key**, pick the scopes, and copy the key. It is shown once.

### 2. List your channels

```bash
curl https://api.paytosocial.com/api/v1/channels \
  -H "Authorization: Bearer $PAYTOSOCIAL_API_KEY" \
  -H "Accept: application/json"
```

### 3. Schedule a post

```bash
curl -X POST https://api.paytosocial.com/api/v1/posts \
  -H "Authorization: Bearer $PAYTOSOCIAL_API_KEY" \
  -H "Content-Type: application/json" \
  -H "Accept: application/json" \
  -d '{
    "content": "Hello from the PayToSocial API",
    "targets": [
      { "channel_id": "0f8e6c1a-3b9d-4c2e-8f71-2a5d9e4b7c10" }
    ],
    "scheduled_for": "2026-10-20T09:00:00Z"
  }'
```

---

## Authentication

Send the key as a Bearer token:

```http
Authorization: Bearer ptsl_live_AbCdEfGhIjKlMnOpQrSt
```

- Keys look like `ptsl_live_` followed by 20 letters or digits. There are no test keys:
  every key acts on real accounts.
- A key belongs to one workspace. Every request acts on that workspace, so there is no
  workspace ID in most paths.
- A key can have an expiry date and an IP allow-list. Unknown, revoked or expired keys, keys
  used from an address outside the allow-list, and requests that carry both a key and a
  dashboard session cookie all get `401 authentication_error`.
- Posts created with a key are authored by the user who created the key.

Never put keys in client-side code or commit them. Revoke a leaked key in the dashboard and
create a new one.

---

## API Scopes

Each endpoint needs one scope. A key without it gets `403 authorization_error` (`FORBIDDEN`).
A key with the `admin` scope passes every scope check.

| Scope            | Grants                                          |
| ---------------- | ----------------------------------------------- |
| `posts:read`     | List and get posts, post analytics              |
| `posts:write`    | Create, update, delete and publish posts; batch |
| `accounts:read`  | List channels                                   |
| `media:write`    | Upload media                                    |
| `webhooks:read`  | List webhook endpoints and their deliveries     |
| `webhooks:write` | Create, update and delete endpoints; redeliver  |
| `analytics:read` | Workspace analytics                             |
| `admin`          | Every scope above                               |

The dashboard also offers `accounts:write`, `media:read`, `billing:read`, `workspaces:read` and
`workspaces:write`; no public endpoint uses them today.

---

## Endpoints

All paths are relative to the base URL (`…/api/v1`).

### Posts

| Method          | Path                    | Scope         | Description                               |
| --------------- | ----------------------- | ------------- | ----------------------------------------- |
| `GET`           | `/posts`                | `posts:read`  | List posts (paginated, filterable)        |
| `POST`          | `/posts`                | `posts:write` | Create a draft or scheduled post          |
| `GET`           | `/posts/{post}`         | `posts:read`  | Get one post with its targets             |
| `PUT` / `PATCH` | `/posts/{post}`         | `posts:write` | Update content, media, schedule, targets  |
| `DELETE`        | `/posts/{post}`         | `posts:write` | Delete a draft, scheduled or failed post  |
| `POST`          | `/posts/{post}/publish` | `posts:write` | Publish now (returns `202`)               |
| `POST`          | `/batch`                | `posts:write` | Up to 100 create/update/delete operations |

### Media and channels

| Method | Path        | Scope           | Description                   |
| ------ | ----------- | --------------- | ----------------------------- |
| `POST` | `/media`    | `media:write`   | Upload 1–10 images or videos  |
| `GET`  | `/channels` | `accounts:read` | List the workspace's channels |

Each channel has `id`, `platform`, `kind` (`page`, `organization` for a LinkedIn Company page,
`profile`, `business_account`, `channel`), `name`, `handle`, `avatar_url`, `status`,
`health_status`, `token_expires_at`, `last_post_at` and the login it is reached through
(`connection`: `id`, `provider`, `name`, `status`). Tokens are never returned. Channels are added,
reconnected and removed in the dashboard; the API cannot start an OAuth flow.

### Webhooks

| Method          | Path                                                  | Scope            |
| --------------- | ----------------------------------------------------- | ---------------- |
| `GET`           | `/webhooks`                                           | `webhooks:read`  |
| `POST`          | `/webhooks`                                           | `webhooks:write` |
| `PUT` / `PATCH` | `/webhooks/{webhook}`                                 | `webhooks:write` |
| `DELETE`        | `/webhooks/{webhook}`                                 | `webhooks:write` |
| `GET`           | `/webhooks/{webhook}/deliveries`                      | `webhooks:read`  |
| `POST`          | `/webhooks/{webhook}/deliveries/{delivery}/redeliver` | `webhooks:write` |

### Analytics

| Method | Path                                | Scope            | Description                            |
| ------ | ----------------------------------- | ---------------- | -------------------------------------- |
| `GET`  | `/workspaces/{workspace}/analytics` | `analytics:read` | Counts, per-platform results, timeline |
| `GET`  | `/posts/{post}/analytics`           | `posts:read`     | One post's targets and timing          |

`{workspace}` must be the key's own workspace; any other ID returns `404`. Engagement metrics
(views, likes, …) are not collected yet and are returned as `null`.

### Billing (dashboard session only)

`GET /billing/subscription`, `POST /billing/checkout` and `POST /billing/portal` act on the
signed-in user's own subscription. They use the dashboard's session cookie and do not accept
API keys.

---

## Posts and targets

```json
{
  "content": "Our autumn release is live.",
  "targets": [
    { "channel_id": "0f8e6c1a-3b9d-4c2e-8f71-2a5d9e4b7c10" },
    {
      "channel_id": "7a2c4e91-5d3f-4b8a-9e60-1c7f3a8d2b54",
      "platform_settings": { "privacy_level": "PUBLIC_TO_EVERYONE" }
    }
  ],
  "media_urls": ["https://api.paytosocial.com/storage/media/…/launch.mp4"],
  "scheduled_for": "2026-10-20T09:00:00Z"
}
```

| Field           | Rules                                                                                        |
| --------------- | -------------------------------------------------------------------------------------------- |
| `content`       | Required on create, 1–10,000 characters                                                      |
| `targets`       | Required on create, 1–50 entries, each channel once; replaces all targets on update          |
| `media_urls`    | Up to 10 URLs returned by `POST /media` for this workspace                                   |
| `scheduled_for` | Omit or `null` for a draft; a time must be at least five minutes ahead (`SCHEDULE_TOO_SOON`) |

**Platform settings** (`targets[].platform_settings`). Unknown keys are rejected. Values with
choices are also checked against the channel's own options when the post is saved: a board the
Pinterest account does not have, or a TikTok privacy level the creator cannot use right now,
gives `422` on `targets.{i}.platform_settings.{key}`. When the channel or its login must be
reconnected they cannot be checked: `409 CHANNEL_NEEDS_RECONNECT`; when PayToSocial has lost
access to the channel, `409 CHANNEL_LOST_ACCESS`. Nothing is saved.

| Platform  | Settings                                                                                                                                                                                                                                                                                                                                   |
| --------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| TikTok    | `privacy_level` (required: `PUBLIC_TO_EVERYONE`, `MUTUAL_FOLLOW_FRIENDS`, `FOLLOWER_OF_CREATOR`, `SELF_ONLY`, and one TikTok currently offers the creator); booleans `disable_comment`, `disable_duet`, `disable_stitch` (`false` is refused when the creator turned that interaction off), `brand_content_toggle`, `brand_organic_toggle` |
| YouTube   | `privacy`: `public` (default), `unlisted` or `private`                                                                                                                                                                                                                                                                                     |
| Pinterest | `board_id` (required, one of the account's boards); `board_section_id` (optional, a section of that board)                                                                                                                                                                                                                                 |
| Instagram | `post_type`: `post` (default), `reel` (exactly one video) or `story` (exactly one image or video, no caption)                                                                                                                                                                                                                              |
| Others    | none (a Facebook Page or LinkedIn Company page is its own channel, so there is no page setting)                                                                                                                                                                                                                                            |

**Post status**: `draft` → `scheduled` → `publishing` → `published`, `partially_published` or
`failed`. Posts that are `publishing`, `published` or `partially_published` cannot be updated
or deleted (`409`). **Target status**: `pending`, `publishing`, `processing`, `published`,
`failed`, `reconciliation_required` (outcome unknown; never resent automatically, resolved by a
member in the dashboard).

`POST /posts/{post}/publish` queues every target that is `pending` or `failed` and returns
`202`. Published targets are never sent twice. During the free trial the workspace owner must
have verified their email first (`403 EMAIL_VERIFICATION_REQUIRED`).

### Listing posts

```bash
curl -G https://api.paytosocial.com/api/v1/posts \
  -H "Authorization: Bearer $PAYTOSOCIAL_API_KEY" \
  --data-urlencode "filter[status]=scheduled" \
  --data-urlencode "sort=scheduled_for" \
  -d limit=50 -d page=2
```

Filters: `filter[status]`, `filter[channel_id]`, `filter[from]`, `filter[to]`. Sort:
`created_at`, `updated_at`, `scheduled_for` (prefix `-` for descending; default
`-created_at`). Responses carry `data.posts` and `data.pagination` (`total`, `page`, `limit`,
`total_pages`, `has_next_page`, `has_previous_page`).

### Batch

```json
{
  "operations": [
    {
      "id": "mon",
      "method": "POST",
      "path": "/v1/posts",
      "body": {
        "content": "Monday tip",
        "targets": [{ "channel_id": "…" }],
        "scheduled_for": "2026-10-19T09:00:00Z"
      }
    },
    {
      "id": "move",
      "method": "PATCH",
      "path": "/v1/posts/9b1d3f7e-2c4a-4e8b-a6d0-5f3c7e1a9b24",
      "body": { "scheduled_for": "2026-10-21T09:00:00Z" }
    },
    { "id": "drop", "method": "DELETE", "path": "/v1/posts/4c8a2e6f-1b3d-4f9a-8e72-6d0b5c3a1f87" }
  ]
}
```

Operations run in order and independently: one failure does not undo the others. The response
is `200` with `data.results[]` (`id`, `status`, `success`, then `data` or `error`) and
`data.summary` (`total`, `succeeded`, `failed`). Invalid bodies fail the whole request with
`422` before anything runs.

---

## Webhooks

Create an endpoint with `POST /webhooks` (`url`, `events`). The response contains the signing
`secret` (`whsec_…`) once; store it. A workspace can have up to 10 endpoints. URLs must be
public `https` addresses in production; private and loopback addresses are refused.

**Events**: `post.created`, `post.scheduled`, `post.publishing`, `post.published`,
`post.failed`, `post.deleted`, `account.connected`, `account.disconnected`,
`account.reconnect_required`. The `account.*` events are per channel, with
`{ workspace_id, channel_id, platform, name, handle }`: `account.connected` when a channel is
added, `account.disconnected` when it is removed, and `account.reconnect_required` once for
each channel of a login that must be reconnected.

```json
{
  "type": "post.published",
  "timestamp": "2026-10-13T09:00:04.512331Z",
  "data": {
    "workspace_id": "3f1e9a2c-…",
    "post_id": "9b1d3f7e-…",
    "target_id": "c2e4a6b8-…",
    "platform": "linkedin",
    "status": "published"
  }
}
```

Payloads hold IDs and status only; fetch the rest through the API. `post.publishing`,
`post.published` and `post.failed` are sent per target.

**Signing** follows [Standard Webhooks](https://www.standardwebhooks.com/) v1. Each request has
`webhook-id`, `webhook-timestamp` and `webhook-signature` headers. The signature is
`v1,` + base64 HMAC-SHA256 of `{webhook-id}.{webhook-timestamp}.{raw body}`, keyed with the
base64-decoded part of the secret after `whsec_`. Any Standard Webhooks library verifies it;
by hand in Node.js:

```javascript
import crypto from 'node:crypto';

function verify(rawBody, headers, secret) {
  const id = headers['webhook-id'];
  const timestamp = headers['webhook-timestamp'];
  if (Math.abs(Date.now() / 1000 - Number(timestamp)) > 300) return false; // replay window
  const key = Buffer.from(secret.slice('whsec_'.length), 'base64');
  const expected = crypto
    .createHmac('sha256', key)
    .update(`${id}.${timestamp}.${rawBody}`)
    .digest('base64');
  return headers['webhook-signature']
    .split(' ')
    .some(
      (sig) =>
        sig.startsWith('v1,') &&
        crypto.timingSafeEqual(Buffer.from(sig.slice(3)), Buffer.from(expected))
    );
}
```

Use `webhook-id` to drop duplicates: it stays the same across retries and redeliveries.

**Delivery and retries**: answer any `2xx` within 15 seconds; redirects are not followed.
Otherwise the delivery is retried after about 1 min, 5 min, 30 min, 2 h, 6 h and 12 h (plus up
to 10% jitter, or later if you send `Retry-After`, up to one day). After the seventh attempt it
is `failed`. Ten failed deliveries in a row set the endpoint to `failed` and email the
workspace owner and admins; `410 Gone` disables it immediately. Re-enable an endpoint with
`PATCH /webhooks/{webhook}` (`"status": "active"`) and resend a failed delivery with
`POST /webhooks/{webhook}/deliveries/{delivery}/redeliver`. No events are sent while the
workspace has no active subscription or trial.

---

## Error Handling

```json
{
  "error": {
    "type": "validation_error",
    "message": "The content field is required.",
    "code": "VALIDATION_FAILED",
    "request_id": "req_6f1c2a4e-0b7d-4f53-9a51-0d2b8e3c1f90",
    "details": { "errors": { "content": ["The content field is required."] } }
  }
}
```

`details.errors` (field → messages) only appears on validation errors. Every response also has
an `X-Request-ID` header; quote it to support. Branch on `type` and `code`, not `message`.

### Status codes

| Status | Meaning                                                                 |
| ------ | ----------------------------------------------------------------------- |
| 200    | OK                                                                      |
| 201    | Created (post, webhook)                                                 |
| 202    | Accepted (publish, redeliver)                                           |
| 400    | Unsupported filter or sort                                              |
| 401    | Missing or invalid credentials                                          |
| 402    | Subscription or trial required (writes only)                            |
| 403    | Missing scope, or email verification required to publish during a trial |
| 404    | Not found, or it belongs to another workspace                           |
| 409    | The resource's state forbids the change                                 |
| 422    | Validation failed                                                       |
| 500    | Server error                                                            |

### Error types

| Type                                                                | Typical codes                                                                                           |
| ------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------- |
| `authentication_error`                                              | `UNAUTHENTICATED`                                                                                       |
| `authorization_error`                                               | `FORBIDDEN`                                                                                             |
| `billing_error`                                                     | `SUBSCRIPTION_REQUIRED`, `EMAIL_VERIFICATION_REQUIRED`, `ALREADY_SUBSCRIBED`, `BILLING_ACCOUNT_MISSING` |
| `validation_error`                                                  | `VALIDATION_FAILED`, `SCHEDULE_TOO_SOON`, `WEBHOOK_LIMIT_REACHED`, `HTTP_ERROR`, `METHOD_NOT_ALLOWED`   |
| `not_found_error`                                                   | `NOT_FOUND`                                                                                             |
| `conflict_error`                                                    | `CONFLICT`, `DELIVERY_NOT_REDELIVERABLE`                                                                |
| `domain_error`                                                      | `DOMAIN_ERROR` (for example editing a published post)                                                   |
| `rate_limit_error`                                                  | `RATE_LIMIT_EXCEEDED`                                                                                   |
| `platform_error`, `media_error`, `api_error`, `service_unavailable` | Upstream failures (502/503)                                                                             |
| `server_error`                                                      | `INTERNAL_ERROR`                                                                                        |

Publishing failures on a platform are not returned as HTTP errors; they appear on the target
(`status: failed`, `error_code`, `error_message`) and in the `post.failed` webhook.

---

## Rate Limits

Creating and updating posts and `POST /batch` allow 60 requests a minute per API key, and their
responses carry `X-RateLimit-Limit` and `X-RateLimit-Remaining`. Saving a post checks Pinterest
boards and TikTok privacy levels with the platform; those checks have their own per-workspace
budget. Other API-key endpoints have no per-key quota today. On a `429` (`RATE_LIMIT_EXCEEDED`),
wait for its `Retry-After` interval.

---

## Best Practices

1. **Keep keys server-side** in environment variables, with only the scopes you need.
2. **Retry safely.** `POST /posts` is not idempotent; after a network error, list posts before
   creating again. Retry `5xx` with backoff; do not retry `4xx` unchanged.
3. **Upload media first**, then reference the returned URLs in `media_urls`.
4. **Use webhooks** instead of polling for publishing results, and de-duplicate on `webhook-id`.
5. **Watch `account.reconnect_required`** and ask the user to reconnect the login in the
   dashboard; posts to its channels fail until they do. A `post.failed` webhook carries the
   target's `error_code`: `CHANNEL_NEEDS_RECONNECT` (reconnect the channel or its login) or
   `CHANNEL_LOST_ACCESS` (PayToSocial lost access to the channel; check its permissions on the
   platform, then reconnect it). `GET /channels` returns `unhealthy_scheduled_posts` so you can
   warn before they fail.

---

## Billing

- One plan: **$49/month**, every feature included. New accounts get one **30-day free trial**
  without a card.
- Access follows the **workspace owner**: invited members never pay.
- Without an active subscription or trial, reads keep working and every `POST`, `PUT`, `PATCH`
  and `DELETE` returns `402` with code `SUBSCRIPTION_REQUIRED`. Scheduled posts that come due
  meanwhile are not sent: their targets fail with `error_code` `SUBSCRIPTION_REQUIRED` (they are
  not held back to go out late). Webhooks are not sent either.
- Subscribe, update the card, see invoices or cancel in **Dashboard → Billing** (Stripe).

---

## SDKs

There are no official SDKs. Any HTTP client works; [`openapi.yaml`](./openapi.yaml) can generate
a typed client, and the [Postman collection](./postman-collection.json) is ready to import.

---

## Support

- **Email**: support@paytosocial.com (include the `X-Request-ID`)
- **Changelog**: [CHANGELOG.md](./CHANGELOG.md)

## Legal

Use of the API is subject to the [Terms of Service](https://paytosocial.com/terms) and
[Privacy Policy](https://paytosocial.com/privacy).
