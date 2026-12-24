# PayToSocial API - Quickstart Guide

Schedule your first post through the API in about five minutes.

---

## Prerequisites

- A PayToSocial account with an active trial or the $49/month subscription. During the 30-day
  free trial, verify your email address before publishing.
- At least one channel added in **Dashboard → Accounts** (a Facebook Page, a LinkedIn profile
  or Company page, an X profile…).
- `curl`, Node.js 18+ or Python 3 with `requests`.

The examples use the production base URL. For a local or self-hosted Laravel API, use
`http://localhost:8000/api/v1` instead.

---

## Step 1: Create an API key

1. Open **Dashboard → Integrations → API keys** (workspace owners and admins).
2. Click **Create API key**, name it, and pick the scopes. For this guide: `accounts:read`,
   `posts:read`, `posts:write`, `media:write`.
3. Copy the key (`ptsl_live_…`). It is shown only once.

```bash
export PAYTOSOCIAL_API_KEY="ptsl_live_xxxxxxxxxxxxxxxxxxxx"
export PAYTOSOCIAL_API="https://api.paytosocial.com/api/v1"
```

---

## Step 2: List your channels

### cURL

```bash
curl "$PAYTOSOCIAL_API/channels" \
  -H "Authorization: Bearer $PAYTOSOCIAL_API_KEY" \
  -H "Accept: application/json"
```

```json
{
  "success": true,
  "data": {
    "channels": [
      {
        "id": "0f8e6c1a-3b9d-4c2e-8f71-2a5d9e4b7c10",
        "platform": "linkedin",
        "kind": "profile",
        "name": "Dana Rivera",
        "handle": null,
        "avatar_url": null,
        "status": "active",
        "health_status": "healthy",
        "token_expires_at": "2026-12-10T08:00:00+00:00",
        "last_post_at": null,
        "scheduled_posts": 0,
        "connection": {
          "id": "6a2d…",
          "provider": "linkedin",
          "name": "Dana Rivera",
          "status": "active"
        },
        "created_at": "2026-10-01T10:00:00+00:00"
      }
    ],
    "total": 1,
    "unhealthy_scheduled_posts": { "needs_reconnect": 0, "lost_access": 0 }
  }
}
```

Keep the `id`: it is the `channel_id` you post to. Channels with
`health_status: needs_attention` should be reconnected in the dashboard soon.

### Node.js

```javascript
const API = process.env.PAYTOSOCIAL_API ?? 'https://api.paytosocial.com/api/v1';
const headers = {
  Authorization: `Bearer ${process.env.PAYTOSOCIAL_API_KEY}`,
  Accept: 'application/json',
};

const res = await fetch(`${API}/channels`, { headers });
const { data } = await res.json();
console.log(data.channels.map((c) => `${c.platform} ${c.kind} ${c.name} ${c.id}`));
```

### Python

```python
import os
import requests

API = os.environ.get("PAYTOSOCIAL_API", "https://api.paytosocial.com/api/v1")
HEADERS = {
    "Authorization": f"Bearer {os.environ['PAYTOSOCIAL_API_KEY']}",
    "Accept": "application/json",
}

channels = requests.get(f"{API}/channels", headers=HEADERS).json()["data"]["channels"]
for channel in channels:
    print(channel["platform"], channel["kind"], channel["name"], channel["id"])
```

---

## Step 3: Schedule a post

One post can target several channels. `scheduled_for` must be at least five minutes ahead;
leave it out to create a draft.

### cURL

```bash
curl -X POST "$PAYTOSOCIAL_API/posts" \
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

`201 Created`:

```json
{
  "success": true,
  "data": {
    "id": "9b1d3f7e-2c4a-4e8b-a6d0-5f3c7e1a9b24",
    "user_id": "5d7f9b1c-…",
    "workspace_id": "3f1e9a2c-…",
    "content": "Hello from the PayToSocial API",
    "media_urls": [],
    "status": "scheduled",
    "scheduled_for": "2026-10-20T09:00:00+00:00",
    "published_at": null,
    "targets": [
      {
        "id": "c2e4a6b8-…",
        "channel_id": "0f8e6c1a-3b9d-4c2e-8f71-2a5d9e4b7c10",
        "platform": "linkedin",
        "status": "pending",
        "platform_settings": {},
        "external_post_id": null,
        "external_url": null,
        "error_code": null,
        "error_message": null,
        "attempts": 0,
        "published_at": null
      }
    ],
    "created_at": "2026-10-13T09:00:00+00:00",
    "updated_at": "2026-10-13T09:00:00+00:00"
  }
}
```

### Node.js

```javascript
const res = await fetch(`${API}/posts`, {
  method: 'POST',
  headers: { ...headers, 'Content-Type': 'application/json' },
  body: JSON.stringify({
    content: 'Hello from the PayToSocial API',
    targets: [{ channel_id: channelId }],
    scheduled_for: new Date(Date.now() + 60 * 60 * 1000).toISOString(), // in one hour
  }),
});
const body = await res.json();
if (!res.ok)
  throw new Error(`${body.error.code}: ${body.error.message} (${body.error.request_id})`);
console.log('Scheduled', body.data.id);
```

### Python

```python
from datetime import datetime, timedelta, timezone

response = requests.post(
    f"{API}/posts",
    headers=HEADERS,
    json={
        "content": "Hello from the PayToSocial API",
        "targets": [{"channel_id": channels[0]["id"]}],
        "scheduled_for": (datetime.now(timezone.utc) + timedelta(hours=1)).isoformat(),
    },
)
body = response.json()
if not response.ok:
    raise RuntimeError(f"{body['error']['code']}: {body['error']['message']}")
print("Scheduled", body["data"]["id"])
```

### Platform settings

Some platforms need settings per target:

```json
{
  "content": "Behind the scenes",
  "targets": [
    {
      "channel_id": "<tiktok channel>",
      "platform_settings": { "privacy_level": "PUBLIC_TO_EVERYONE" }
    },
    { "channel_id": "<youtube channel>", "platform_settings": { "privacy": "unlisted" } }
  ],
  "media_urls": ["<url from step 4>"]
}
```

TikTok requires `privacy_level`; YouTube takes `privacy`, Pinterest requires `board_id` (and
takes `board_section_id`), and Instagram takes `post_type`. To post to
a Facebook Page or a LinkedIn Company page, target that Page's own channel. See the
[README](./README.md#posts-and-targets) for the full list.

---

## Step 4: Upload media

Upload files first, then put the returned URLs in `media_urls`. Only URLs uploaded to your
workspace are accepted.

### cURL

```bash
curl -X POST "$PAYTOSOCIAL_API/media" \
  -H "Authorization: Bearer $PAYTOSOCIAL_API_KEY" \
  -H "Accept: application/json" \
  -F "files[]=@photo.jpg"
```

```json
{
  "success": true,
  "data": {
    "files": [
      {
        "url": "https://api.paytosocial.com/storage/media/3f1e9a2c-…/Xk2…jpg",
        "filename": "photo.jpg",
        "size": 1024000,
        "type": "image/jpeg"
      }
    ],
    "total": 1
  }
}
```

Up to 10 files per request, 50 MB each: JPEG, PNG, GIF, WebP, MP4, MOV, AVI, WebM, MKV.

### Node.js

```javascript
import { readFile } from 'node:fs/promises';

const form = new FormData();
form.append(
  'files[]',
  new Blob([await readFile('photo.jpg')], { type: 'image/jpeg' }),
  'photo.jpg'
);

const upload = await fetch(`${API}/media`, { method: 'POST', headers, body: form });
const mediaUrl = (await upload.json()).data.files[0].url;
```

### Python

```python
with open("photo.jpg", "rb") as f:
    upload = requests.post(f"{API}/media", headers=HEADERS, files=[("files[]", ("photo.jpg", f, "image/jpeg"))])
media_url = upload.json()["data"]["files"][0]["url"]
```

---

## Step 5: Publish now and check the result

```bash
curl -X POST "$PAYTOSOCIAL_API/posts/9b1d3f7e-2c4a-4e8b-a6d0-5f3c7e1a9b24/publish" \
  -H "Authorization: Bearer $PAYTOSOCIAL_API_KEY" \
  -H "Accept: application/json"
```

The API answers `202 Accepted` with the post in `publishing` state. Delivery runs in the
background; fetch the post to see each target's result:

```bash
curl "$PAYTOSOCIAL_API/posts/9b1d3f7e-2c4a-4e8b-a6d0-5f3c7e1a9b24" \
  -H "Authorization: Bearer $PAYTOSOCIAL_API_KEY" \
  -H "Accept: application/json"
```

Each target ends `published` (with `external_url`) or `failed` (with `error_code` and
`error_message`). Publishing again retries only the failed targets.

---

## Step 6: Get results by webhook

Instead of polling, register an endpoint (key scope `webhooks:write`):

```bash
curl -X POST "$PAYTOSOCIAL_API/webhooks" \
  -H "Authorization: Bearer $PAYTOSOCIAL_API_KEY" \
  -H "Content-Type: application/json" \
  -H "Accept: application/json" \
  -d '{ "url": "https://example.com/hooks/paytosocial", "events": ["post.published", "post.failed"] }'
```

Save `data.secret` (`whsec_…`); it is not shown again. Verify every request with the
[Standard Webhooks](https://www.standardwebhooks.com/) signature as shown in the
[README](./README.md#webhooks), answer `2xx` quickly, and de-duplicate on the `webhook-id`
header.

---

## Next Steps

### Handle errors

Every error uses one shape:

```json
{
  "error": {
    "type": "billing_error",
    "message": "An active subscription or free trial is required.",
    "code": "SUBSCRIPTION_REQUIRED",
    "request_id": "req_6f1c2a4e-0b7d-4f53-9a51-0d2b8e3c1f90"
  }
}
```

Branch on `error.code`, log `error.request_id`, and retry only `5xx` responses with backoff.

### Explore more

- [README](./README.md): every endpoint, scopes, webhooks, errors
- [openapi.yaml](./openapi.yaml): the full specification
- [Postman collection](./postman-collection.json)
- Batch up to 100 post changes with `POST /batch`
- Analytics: `GET /workspaces/{workspace}/analytics` and `GET /posts/{post}/analytics`

---

## Troubleshooting

### `401 UNAUTHENTICATED`

The key is missing, mistyped, revoked or expired, the request came from an IP outside the
key's allow-list, or the request also carried a dashboard session cookie. Check the header is
exactly `Authorization: Bearer ptsl_…`.

### `403 FORBIDDEN`

The key lacks the scope this endpoint needs (see the scope table in the README). Create a key
with the right scopes.

### `403 EMAIL_VERIFICATION_REQUIRED`

During the free trial the workspace owner must verify their email before publishing.

### `402 SUBSCRIPTION_REQUIRED`

The workspace owner's trial ended or the subscription lapsed. Reads still work; the owner
subscribes in **Dashboard → Billing** to restore writes.

### `404 NOT_FOUND`

The ID does not exist or belongs to another workspace. A `channel_id` from another workspace,
or of a channel that was removed, also returns `404`.

### `409 DOMAIN_ERROR`

The post is `publishing`, `published` or `partially_published` and can no longer be edited or
deleted.

### `422 SCHEDULE_TOO_SOON`

`scheduled_for` must be at least five minutes in the future. Send UTC timestamps with an
offset, for example `2026-10-20T09:00:00Z`.

---

## Support

Email support@paytosocial.com with the `X-Request-ID` of the failing request.
