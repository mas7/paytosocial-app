import { composerInitialFromPost, scheduledDays, toComposerAccounts, toComposerTemplates } from '@/app/dashboard/posts/new/composer-data';
import type { ApiChannel, ApiPost, ApiTarget, ApiTemplate } from '@/lib/api/contracts';

const NOW = Date.parse('2026-10-13T12:00:00Z');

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
  connection: { id: 'c1', provider: 'x', name: 'Acme', status: 'active' },
  ...overrides,
});

const target = (overrides: Partial<ApiTarget>): ApiTarget => ({
  id: 't1',
  channel_id: 'a1',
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
  content: 'Hello',
  media_urls: [],
  status: 'scheduled',
  scheduled_for: '2026-10-20T09:00:00+00:00',
  published_at: null,
  targets: [target({})],
  created_at: '2026-10-01T09:00:00+00:00',
  updated_at: '2026-10-01T09:00:00+00:00',
  ...overrides,
});

beforeAll(() => {
  jest.useFakeTimers().setSystemTime(NOW);
});
afterAll(() => {
  jest.useRealTimers();
});

it('maps channels to composer pills with their kind, avatar, health and a helpful second line', () => {
  expect(
    toComposerAccounts([
      channel({ avatar_url: 'https://cdn.test/acme.jpg' }),
      channel({ id: 'a2', platform: 'linkedin', kind: 'organization', name: 'Acme Inc', handle: null, health_status: 'needs_attention', token_expires_at: '2026-10-16T12:00:00Z' }),
      channel({ id: 'a3', platform: 'facebook', kind: 'page', name: 'Acme Cafe', handle: null, health_status: 'disconnected' }),
      channel({ id: 'a4', platform: 'linkedin', kind: 'organization', name: 'Acme Labs', handle: 'acme-labs' }),
    ])
  ).toEqual([
    { id: 'a1', platform: 'x', handle: '@acme', sub: 'Profile', health: 'ok', initials: 'A', avatarUrl: 'https://cdn.test/acme.jpg', displayName: 'Acme', organization: false },
    { id: 'a2', platform: 'li', handle: 'Acme Inc', sub: 'Token expires in 3d', health: 'warn', initials: 'AI', avatarUrl: undefined, displayName: 'Acme Inc', organization: true },
    { id: 'a3', platform: 'fb', handle: 'Acme Cafe', sub: 'Page', health: 'down', initials: 'AC', avatarUrl: undefined, displayName: 'Acme Cafe', organization: false },
    { id: 'a4', platform: 'li', handle: 'Acme Labs', sub: 'Company page', health: 'ok', initials: 'AL', avatarUrl: undefined, displayName: 'Acme Labs', organization: true },
  ]);
});

it('maps templates with their text', () => {
  const template = { id: 'tpl', name: 'Launch', content: 'We launched', category: 'announcement' } as ApiTemplate;
  expect(toComposerTemplates([template])).toEqual([{ id: 'tpl', name: 'Launch', text: 'We launched', sub: 'announcement' }]);
});

it('counts scheduled posts per local day for the date picker dots', () => {
  const days = scheduledDays([
    post({ id: 'p1', scheduled_for: '2026-10-20T09:00:00+00:00' }),
    post({ id: 'p2', scheduled_for: '2026-10-20T10:00:00+00:00' }),
    post({ id: 'p3', status: 'draft', scheduled_for: null }),
  ]);
  const key = (iso: string) => {
    const d = new Date(iso);
    return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
  };
  expect(days).toEqual({ [key('2026-10-20T09:00:00Z')]: 2 });
});

it('preselects every target channel and restores its settings and the media of an edited post', () => {
  const initial = composerInitialFromPost(
    post({
      content: 'Clip',
      media_urls: ['https://cdn.test/a.mp4', 'https://cdn.test/b.png'],
      targets: [
        target({ channel_id: 'tt1', platform: 'tiktok', platform_settings: { privacy_level: 'SELF_ONLY', disable_comment: true } }),
        target({ id: 't2', channel_id: 'fb1', platform: 'facebook' }),
      ],
    })
  );

  expect(initial).toMatchObject({
    accountIds: ['tt1', 'fb1'],
    text: 'Clip',
    scheduledFor: '2026-10-20T09:00:00+00:00',
    media: [
      { id: 'm0', url: 'https://cdn.test/a.mp4', video: true },
      { id: 'm1', url: 'https://cdn.test/b.png', video: false },
    ],
    settings: {
      tt1: expect.objectContaining({ ttPrivacy: 'SELF_ONLY', ttComments: false }),
    },
  });
  expect(initial.settings).not.toHaveProperty('fb1');
});

it('restores the board, section, YouTube privacy, TikTok privacy level and Instagram post type of an edited post', () => {
  const initial = composerInitialFromPost(
    post({
      targets: [
        target({ channel_id: 'pi1', platform: 'pinterest', platform_settings: { board_id: 'board-1', board_section_id: 'sec-1' } }),
        target({ id: 't2', channel_id: 'yt1', platform: 'youtube', platform_settings: { privacy: 'unlisted' } }),
        target({ id: 't3', channel_id: 'tt1', platform: 'tiktok', platform_settings: { privacy_level: 'FOLLOWER_OF_CREATOR' } }),
        target({ id: 't4', channel_id: 'ig1', platform: 'instagram', platform_settings: { post_type: 'reel' } }),
        target({ id: 't5', channel_id: 'pi2', platform: 'pinterest', platform_settings: { board_id: 'board-2' } }),
      ],
    })
  );

  expect(initial.settings).toEqual({
    pi1: { piBoard: 'board-1', piSection: 'sec-1' },
    yt1: { ytPrivacy: 'unlisted' },
    tt1: expect.objectContaining({ ttPrivacy: 'FOLLOWER_OF_CREATOR' }),
    ig1: { igType: 'reel' },
    pi2: { piBoard: 'board-2', piSection: null },
  });
});
