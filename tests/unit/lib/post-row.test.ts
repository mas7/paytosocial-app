import type { ApiChannel, ApiMember, ApiPost, ApiTarget } from '@/lib/api/contracts';
import { accountsLabel, fmtDay, fmtTime, networksLabel, postOrder, retryableTargets, toPostRow } from '@/lib/post-row';

const account = (id: string, platform: string, handle: string | null, name: string): ApiChannel => ({
  id,
  platform,
  kind: 'profile',
  name,
  handle,
  avatar_url: null,
  status: 'active',
  health_status: 'healthy',
  token_expires_at: null,
  last_post_at: null,
  scheduled_posts: 0,
  connection: null,
});

const accounts = [account('a-x', 'twitter', 'acme', 'Acme'), { ...account('a-li', 'linkedin', null, 'Acme Inc'), kind: 'organization' as const, avatar_url: 'https://cdn.test/acme.png' }];

const target = (overrides: Partial<ApiTarget>): ApiTarget => ({
  id: 't-x',
  channel_id: 'a-x',
  platform: 'twitter',
  status: 'pending',
  platform_settings: {},
  external_post_id: null,
  external_url: null,
  error_code: null,
  error_message: null,
  attempts: 0,
  published_at: null,
  ...overrides,
});

const post = (overrides: Partial<ApiPost>): ApiPost => ({
  id: 'p1',
  user_id: 'u1',
  workspace_id: 'w1',
  content: 'Launch notes\nMore detail',
  media_urls: [],
  status: 'scheduled',
  scheduled_for: '2026-10-20T09:00:00+00:00',
  published_at: null,
  targets: [target({}), target({ id: 't-li', channel_id: 'a-li', platform: 'linkedin' })],
  created_at: '2026-10-01T09:00:00+00:00',
  updated_at: '2026-10-02T09:00:00+00:00',
  ...overrides,
});

it('keeps every target and leads with the first one', () => {
  const row = toPostRow(post({}), accounts);

  expect(row).toMatchObject({
    id: 'p1',
    platform: 'x',
    accountId: 'a-x',
    accountHandle: '@acme',
    title: 'Launch notes',
    status: 'scheduled',
    scheduledFor: '2026-10-20T09:00:00+00:00',
  });
  expect(row.targets).toEqual([
    { id: 't-x', accountId: 'a-x', platform: 'x', accountHandle: '@acme', accountName: 'Acme', username: 'acme', avatarUrl: null, organization: false, status: 'pending', errorMessage: null, url: null, publishedAt: null, settings: {} },
    { id: 't-li', accountId: 'a-li', platform: 'li', accountHandle: 'Acme Inc', accountName: 'Acme Inc', username: null, avatarUrl: 'https://cdn.test/acme.png', organization: true, status: 'pending', errorMessage: null, url: null, publishedAt: null, settings: {} },
  ]);
  expect(accountsLabel(row)).toBe('@acme +1 more');
  expect(networksLabel(row)).toBe('X and LinkedIn');
});

it('shows a partly published post with the first failure and the first live link', () => {
  const row = toPostRow(
    post({
      status: 'partially_published',
      published_at: '2026-10-20T09:01:00+00:00',
      targets: [
        target({ status: 'published', external_url: 'https://x.test/1', published_at: '2026-10-20T09:01:00+00:00' }),
        target({ id: 't-li', channel_id: 'a-li', platform: 'linkedin', status: 'failed', error_message: 'Token expired' }),
      ],
    }),
    accounts
  );

  expect(row).toMatchObject({ status: 'partial', errorMessage: 'Token expired', platformPostUrl: 'https://x.test/1' });
  expect(retryableTargets(row).map((t) => t.id)).toEqual(['t-li']);
});

it('surfaces an unknown outcome as the post error and never offers it for retry', () => {
  const row = toPostRow(
    post({
      status: 'failed',
      targets: [target({ status: 'reconciliation_required', error_message: 'The platform did not confirm whether the post went live.' })],
    }),
    accounts
  );

  expect(row.errorMessage).toBe('The platform did not confirm whether the post went live.');
  expect(retryableTargets(row)).toEqual([]);
});

it('names a removed account and falls back for unknown statuses', () => {
  const row = toPostRow(post({ status: 'mystery', targets: [target({ channel_id: 'gone' })] }), accounts);

  expect(row.status).toBe('draft');
  expect(row.accountHandle).toBe('Removed account');
  expect(accountsLabel(row)).toBe('Removed account');
});

const member = (user_id: string, name: string | null): ApiMember => ({
  id: `m-${user_id}`,
  user_id,
  role: 'member',
  name,
  email: `${user_id}@acme.test`,
  image: null,
  joined_at: '2026-09-01T00:00:00Z',
  invited_by: null,
});

it('names who created the post from the team, and nobody when they left it', () => {
  expect(toPostRow(post({}), accounts, [member('u1', 'Sara Malik')]).createdBy).toEqual({ id: 'u1', name: 'Sara Malik', image: null });
  expect(toPostRow(post({}), accounts, [member('u1', null)]).createdBy).toEqual({ id: 'u1', name: 'u1@acme.test', image: null });
  expect(toPostRow(post({}), accounts, []).createdBy).toBeNull();
});

it('says a day the way people do and a time in 12-hour form', () => {
  const now = new Date(2026, 9, 17, 18, 30).getTime();

  expect(fmtDay(new Date(2026, 9, 17, 9, 0).toISOString(), now)).toBe('Today');
  expect(fmtDay(new Date(2026, 9, 18, 7, 0).toISOString(), now)).toBe('Tomorrow');
  expect(fmtDay(new Date(2026, 9, 16, 23, 0).toISOString(), now)).toBe('Yesterday');
  expect(fmtDay(new Date(2026, 9, 19, 10, 0).toISOString(), now)).toBe('Mon 19 Oct');
  expect(fmtTime(new Date(2026, 9, 19, 14, 5).toISOString())).toBe('2:05 PM');
});

it('orders posts newest first by when they were created, whatever their status', () => {
  const made = (id: string, created: string, status: string) => toPostRow(post({ id, status, created_at: created }), accounts);
  const rows = [
    made('old-failed', '2026-10-01T09:00:00Z', 'failed'),
    made('newest-published', '2026-10-09T09:00:00Z', 'published'),
    made('middle-scheduled', '2026-10-05T09:00:00Z', 'scheduled'),
    made('older-draft', '2026-10-03T09:00:00Z', 'draft'),
  ];

  expect([...rows].sort(postOrder).map((r) => r.id)).toEqual(['newest-published', 'middle-scheduled', 'older-draft', 'old-failed']);
});
