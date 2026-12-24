/**
 * The frontend ↔ Laravel API contract.
 *
 * `fixtures/laravel-routes.json` is a snapshot of every /api/v1 route Laravel serves; the backend test
 * tests/Feature/Api/RouteSnapshotTest.php fails whenever it drifts from the real routes. This file checks
 * the other side: every call the frontend makes exists there, the public OpenAPI document covers every
 * API-key route, and no page or component reaches the legacy Next.js backend.
 */
import fs from 'node:fs';
import path from 'node:path';

interface LaravelRoute {
  method: string;
  path: string;
  auth: 'session' | 'api_key' | 'public';
}

const root = process.cwd();
const routes = JSON.parse(fs.readFileSync(path.join(root, 'tests/contract/fixtures/laravel-routes.json'), 'utf8')) as LaravelRoute[];

/** Path parameters are compared by position, not by name. */
const normalize = (p: string) => p.replace(/\{[^}]+\}/g, '{}');
const served = new Set(routes.map((r) => `${r.method} ${normalize(r.path)}`));

/**
 * Every Laravel endpoint the dashboard, auth and public pages call (apiBrowser / apiServer).
 * Add a line here with each new call; the test proves Laravel serves it.
 */
const FRONTEND_CALLS = `
GET /api/v1/me
DELETE /api/v1/me
GET /api/v1/me/export
GET /api/v1/me/preferences
PATCH /api/v1/me/preferences
GET /api/v1/me/notifications
POST /api/v1/me/notifications/read-all
POST /api/v1/me/notifications/{}/read
POST /api/v1/contact
GET /api/v1/billing/subscription
POST /api/v1/billing/checkout
POST /api/v1/billing/portal
GET /api/v1/workspaces
POST /api/v1/workspaces
PATCH /api/v1/workspaces/{}
DELETE /api/v1/workspaces/{}
GET /api/v1/workspaces/{}/plan
GET /api/v1/workspaces/{}/team
POST /api/v1/workspaces/{}/invitations
POST /api/v1/workspaces/{}/invitations/{}/cancel
POST /api/v1/workspaces/{}/invitations/{}/reissue
PATCH /api/v1/workspaces/{}/members/{}
DELETE /api/v1/workspaces/{}/members/{}
GET /api/v1/invitations/{}
POST /api/v1/invitations/accept
GET /api/v1/workspaces/{}/posts
POST /api/v1/workspaces/{}/posts
GET /api/v1/workspaces/{}/posts/{}
PATCH /api/v1/workspaces/{}/posts/{}
DELETE /api/v1/workspaces/{}/posts/{}
POST /api/v1/workspaces/{}/posts/{}/publish
POST /api/v1/workspaces/{}/posts/bulk-delete
POST /api/v1/workspaces/{}/publishing-targets/{}/resolve
POST /api/v1/workspaces/{}/media
GET /api/v1/workspaces/{}/social-accounts/platforms
POST /api/v1/workspaces/{}/social-accounts/oauth/{}
GET /api/v1/workspaces/{}/channels
DELETE /api/v1/workspaces/{}/channels/{}
GET /api/v1/workspaces/{}/channels/{}/options/{}
GET /api/v1/workspaces/{}/connections
DELETE /api/v1/workspaces/{}/connections/{}
GET /api/v1/workspaces/{}/connections/{}/destinations
POST /api/v1/workspaces/{}/connections/{}/channels
POST /api/v1/workspaces/{}/connections/{}/refresh
GET /api/v1/workspaces/{}/templates
POST /api/v1/workspaces/{}/templates
PATCH /api/v1/workspaces/{}/templates/{}
DELETE /api/v1/workspaces/{}/templates/{}
POST /api/v1/workspaces/{}/templates/{}/use
GET /api/v1/workspaces/{}/analytics/outcomes
GET /api/v1/workspaces/{}/api-keys
POST /api/v1/workspaces/{}/api-keys
POST /api/v1/workspaces/{}/api-keys/{}/revoke
GET /api/v1/workspaces/{}/webhooks
POST /api/v1/workspaces/{}/webhooks
PATCH /api/v1/workspaces/{}/webhooks/{}
DELETE /api/v1/workspaces/{}/webhooks/{}
GET /api/v1/workspaces/{}/webhooks/{}/deliveries
POST /api/v1/workspaces/{}/webhooks/{}/deliveries/{}/redeliver
POST /api/v1/workspaces/{}/assistant/messages
POST /api/v1/workspaces/{}/assistant/rewrite
GET /api/v1/workspaces/{}/assistant/conversations
GET /api/v1/workspaces/{}/assistant/conversations/{}
DELETE /api/v1/workspaces/{}/assistant/conversations/{}
POST /api/v1/workspaces/{}/assistant/proposals/{}/confirm
POST /api/v1/workspaces/{}/assistant/proposals/{}/discard
GET /api/v1/admin/users
POST /api/v1/admin/users/{}/impersonate
DELETE /api/v1/admin/impersonation
GET /api/v1/admin/platforms
PATCH /api/v1/admin/platforms/{}
GET /api/v1/admin/operations/health
GET /api/v1/admin/operations/failed-jobs
POST /api/v1/admin/operations/failed-jobs/{}/retry
POST /api/v1/admin/operations/tasks/{}/run
`
  .trim()
  .split('\n');

/** Production frontend code: pages, components, contexts, the proxy and the API client. */
const FRONTEND_DIRS = ['src/app', 'src/components', 'src/contexts', 'src/lib/api'];
const LEGACY_DIRS = ['src/app/api'];

function sourceFiles(dir: string): string[] {
  return fs.readdirSync(path.join(root, dir), { withFileTypes: true }).flatMap((entry) => {
    const relative = path.join(dir, entry.name);
    if (entry.isDirectory()) return LEGACY_DIRS.includes(relative) ? [] : sourceFiles(relative);
    return /\.(ts|tsx)$/.test(entry.name) && !/\.test\.tsx?$/.test(entry.name) ? [relative] : [];
  });
}

const frontendFiles = [...FRONTEND_DIRS.flatMap(sourceFiles), 'src/proxy.ts', 'src/lib/dashboard-context.ts', 'src/lib/auth-client.ts'];

describe('Laravel API contract', () => {
  it('serves every endpoint the frontend calls', () => {
    expect(FRONTEND_CALLS.filter((call) => !served.has(call))).toEqual([]);
  });

  it('lists every literal /api/v1 path written in the frontend', () => {
    const listedPaths = new Set(FRONTEND_CALLS.map((call) => call.split(' ')[1]));
    const literals = frontendFiles.flatMap((file) =>
      [...fs.readFileSync(path.join(root, file), 'utf8').matchAll(/['`](\/api\/v1\/(?:\$\{[^}]*\}|[^'`?\s$])*)/g)].map(([, p]) => ({ file, p }))
    );
    const unlisted = literals
      .map(({ file, p }) => ({ file, p: p.replace(/\$\{[^}]+\}/g, '{}').replace(/\/$/, '') }))
      // A workspace prefix (`/api/v1/workspaces/{}`) is completed with `${base}/…`; the calls above cover those.
      .filter(({ p }) => p !== '/api/v1/workspaces/{}' && !p.endsWith('/{}/assistant') && p !== '/api/v1/billing/{}')
      .filter(({ p }) => !listedPaths.has(p));

    expect(unlisted).toEqual([]);
  });

  it('keeps pages and components off the legacy Next.js backend', () => {
    const legacy = frontendFiles.filter((file) =>
      /@\/infrastructure\/|from ['"]drizzle|better-auth|fetch\((['"`])\/api\//.test(fs.readFileSync(path.join(root, file), 'utf8'))
    );

    expect(legacy).toEqual([]);
  });

  it('documents every API-key route in the public OpenAPI file', () => {
    // The `paths:` map of an OpenAPI file: two-space path keys, four-space operation keys.
    const documented = new Set<string>();
    let currentPath: string | null = null;
    for (const line of fs.readFileSync(path.join(root, 'docs/api/openapi.yaml'), 'utf8').split('\n')) {
      const pathKey = /^ {2}(\/\S*):\s*$/.exec(line);
      const operation = /^ {4}(get|post|put|patch|delete):\s*$/.exec(line);
      if (pathKey) currentPath = pathKey[1];
      else if (/^\S/.test(line)) currentPath = null;
      else if (operation && currentPath) documented.add(`${operation[1].toUpperCase()} ${normalize(`/api${currentPath}`)}`);
    }
    const keyRoutes = routes.filter((r) => r.auth === 'api_key').map((r) => `${r.method} ${normalize(r.path)}`);

    expect(keyRoutes.filter((route) => !documented.has(route))).toEqual([]);
  });

  it('documents the one subscription without pay-per-post operations', () => {
    const specification = fs.readFileSync(path.join(root, 'docs/api/openapi.yaml'), 'utf8');

    expect(specification).toContain('/v1/billing/subscription:');
    expect(specification).toContain('/v1/billing/checkout:');
    expect(specification).toContain('/v1/billing/portal:');
    expect(specification).toContain('price_cents:');
    expect(specification).toContain('enum: [4900]');
    expect(specification).toContain("'402':");
    expect(specification).toContain("code: 'SUBSCRIPTION_REQUIRED'");
    expect(specification).not.toMatch(/pay-per-post|\$0\.75|free_posts|billing\/transactions|payment_amount/);
  });
});
