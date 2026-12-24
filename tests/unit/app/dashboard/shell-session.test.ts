import { buildShellSession, toHomeAccounts } from '@/app/dashboard/shell-session';
import type { ApiChannel, ApiNotification, ApiPost } from '@/lib/api/contracts';

const channel = (overrides: Partial<ApiChannel>): ApiChannel => ({
  id: 'a1',
  platform: 'twitter',
  kind: 'profile',
  name: 'Acme',
  handle: 'acme',
  avatar_url: null,
  status: 'active',
  health_status: 'healthy',
  token_expires_at: null,
  last_post_at: null,
  scheduled_posts: 0,
  connection: null,
  ...overrides,
});

const accounts: ApiChannel[] = [
  channel({ scheduled_posts: 1 }),
  channel({ id: 'a2', platform: 'linkedin', kind: 'organization', name: 'Acme Inc', handle: null, health_status: 'needs_attention', token_expires_at: '2026-10-12T00:00:00Z', scheduled_posts: 2 }),
  channel({ id: 'a3', platform: 'tiktok', name: 'acme.tt', handle: 'acme.tt', health_status: 'disconnected', status: 'lost_access' }),
  channel({
    id: 'a4',
    platform: 'threads',
    name: 'acme.threads',
    handle: 'acme.threads',
    health_status: 'needs_attention',
    connection: { id: 'l4', provider: 'threads', name: 'Acme', status: 'needs_reconnect' },
  }),
];
const unhealthy = { needs_reconnect: 2, lost_access: 1 };

function post(id: string, status: string, accountIds: string[], updatedAt: string, scheduledFor: string | null = null): ApiPost {
  return {
    id,
    user_id: 'u1',
    workspace_id: 'w1',
    content: `Post ${id}\nsecond line`,
    media_urls: [],
    status,
    scheduled_for: scheduledFor,
    published_at: null,
    created_at: updatedAt,
    updated_at: updatedAt,
    targets: accountIds.map((accountId) => ({
      id: `t-${id}-${accountId}`,
      channel_id: accountId,
      platform: accounts.find((a) => a.id === accountId)?.platform ?? 'twitter',
      status: status === 'scheduled' ? 'pending' : status,
      platform_settings: {},
      external_post_id: null,
      external_url: null,
      error_code: null,
      error_message: null,
      attempts: 0,
      published_at: null,
    })),
  };
}

const posts = [
  post('p1', 'scheduled', ['a1', 'a2'], '2026-10-09T10:00:00Z', '2026-10-11T09:00:00Z'),
  post('p2', 'scheduled', ['a2'], '2026-10-08T10:00:00Z', '2026-10-12T09:00:00Z'),
  post('p3', 'draft', ['a1'], '2026-10-10T10:00:00Z'),
];

const notifications: ApiNotification[] = [
  { id: 'n1', type: 'post.publish_failed', data: { post_id: 'p9', excerpt: 'Launch day post', targets: [] }, read_at: null, created_at: '2026-10-10T09:00:00Z' },
  { id: 'n2', type: 'social_account.reconnect_required', data: { platform: 'tiktok', account_username: 'acme.tt' }, read_at: '2026-10-10T09:30:00Z', created_at: '2026-10-10T08:00:00Z' },
  { id: 'n3', type: 'billing.trial_ending', data: { stage: '1_day' }, read_at: null, created_at: '2026-10-09T08:00:00Z' },
];

it('maps account health, whether it needs reconnecting, and the scheduled posts the API counted', () => {
  expect(toHomeAccounts(accounts)).toEqual([
    { id: 'a1', platform: 'x', handle: '@acme', health: 'ok', scheduled: 1, needsReconnect: false },
    { id: 'a2', platform: 'li', handle: 'Acme Inc', health: 'warn', scheduled: 2, needsReconnect: false },
    { id: 'a3', platform: 'tt', handle: '@acme.tt', health: 'down', scheduled: 0, needsReconnect: false },
    { id: 'a4', platform: 'th', handle: '@acme.threads', health: 'warn', scheduled: 0, needsReconnect: true },
  ]);
});

it('carries the scheduled posts going to unhealthy channels', () => {
  const session = buildShellSession({ accounts, unhealthyScheduledPosts: unhealthy, posts, postsTotal: 3, templates: [], notifications, billedTo: null });

  expect(session.unhealthyScheduledPosts).toEqual({ needsReconnect: 2, lostAccess: 1 });
});

it('builds palette rows from the most recently changed posts', () => {
  const session = buildShellSession({ accounts, unhealthyScheduledPosts: unhealthy, posts, postsTotal: 3, templates: [], notifications, billedTo: null });

  expect(session.posts.map((p) => p.id)).toEqual(['p2', 'p1', 'p3']);
  expect(session.posts[0]).toMatchObject({ title: 'Post p2', platform: 'li', status: 'scheduled' });
  expect(session.posts[2].when).toBe('Draft');
  expect(session.postsCount).toBe(3);
});

it('turns stored notifications into shell notifications with links', () => {
  const session = buildShellSession({ accounts, unhealthyScheduledPosts: unhealthy, posts, postsTotal: 3, templates: [], notifications, billedTo: null });

  expect(session.notifications).toEqual(expect.arrayContaining([
    expect.objectContaining({ id: 'n1', tone: 'danger', href: '/dashboard/posts/p9', text: expect.stringContaining('Launch day post') }),
    expect.objectContaining({ id: 'n2', tone: 'warning', href: '/dashboard/accounts', text: expect.stringContaining('@acme.tt') }),
    expect.objectContaining({ id: 'n3', tone: 'warning', href: '/dashboard/billing' }),
  ]));
});

it('passes templates and the owner email through', () => {
  const session = buildShellSession({
    accounts,
    unhealthyScheduledPosts: unhealthy,
    posts,
    postsTotal: 3,
    templates: [{ id: 'tpl1', name: 'Launch', category: 'announcement' }],
    notifications: [],
    billedTo: 'owner@example.com',
  });

  expect(session.templates).toEqual([{ id: 'tpl1', name: 'Launch', category: 'Announcement' }]);
  expect(session.billedTo).toBe('owner@example.com');
});
