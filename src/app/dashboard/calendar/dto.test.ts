import type { ApiChannel, ApiPost, ApiTarget } from '@/lib/api/contracts';

import { hhmm, type PostDto, postTitle, toCalendarPost, toPostDtosFromApi } from './dto';

it('builds calendar values and safe one-line titles', () => {
  const dto: PostDto = {
    id: 'post-1',
    content: 'Launch notes\nThe rest',
    channelId: 'account-1',
    platform: 'li',
    status: 'scheduled',
    when: '2026-09-16T09:30:00.000Z',
    title: 'Launch notes',
    account: 'Acme Studio',
  };
  const calendar = toCalendarPost(dto);

  expect(postTitle('  \n')).toBe('Untitled post');
  expect(calendar).toMatchObject({
    id: 'post-1',
    time: hhmm(new Date(dto.when)),
    title: 'Launch notes',
  });
  expect(calendar.date.getHours()).toBe(0);
});

describe('toPostDtosFromApi', () => {
  const target = (overrides: Partial<ApiTarget> = {}): ApiTarget => ({
    id: 'target-1',
    channel_id: 'account-1',
    platform: 'linkedin',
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

  const apiPost = (overrides: Partial<ApiPost> = {}): ApiPost => ({
    id: 'post-1',
    user_id: 'user-1',
    workspace_id: 'workspace-1',
    content: 'Launch notes\nThe rest',
    media_urls: [],
    status: 'scheduled',
    scheduled_for: '2026-09-16T09:30:00.000Z',
    published_at: null,
    targets: [target()],
    created_at: '2026-09-01T08:00:00.000Z',
    updated_at: '2026-09-01T08:00:00.000Z',
    ...overrides,
  });

  const activity: ApiChannel = {
    id: 'account-1',
    platform: 'linkedin',
    kind: 'organization',
    name: 'Acme Studio',
    handle: 'acme',
    avatar_url: null,
    status: 'active',
    health_status: 'healthy',
    token_expires_at: null,
    last_post_at: null,
    scheduled_posts: 0,
    connection: null,
  };

  it('maps a post through its first target and account', () => {
    expect(toPostDtosFromApi([apiPost()], [activity])[0]).toEqual({
      id: 'post-1',
      content: 'Launch notes\nThe rest',
      channelId: 'account-1',
      platform: 'li',
      status: 'scheduled',
      when: '2026-09-16T09:30:00.000Z',
      title: 'Launch notes',
      account: 'Acme Studio',
      error: undefined,
      url: undefined,
    });
  });

  it('shows a partly published post as failed with the failed target error', () => {
    const dto = toPostDtosFromApi(
      [
        apiPost({
          status: 'partially_published',
          scheduled_for: null,
          published_at: '2026-09-15T08:00:00.000Z',
          targets: [
            target({ status: 'published', external_url: 'https://linkedin.example/p/1' }),
            target({ id: 'target-2', channel_id: 'account-2', platform: 'twitter', status: 'failed', error_message: 'Token expired' }),
          ],
        }),
      ],
      [activity]
    )[0];

    expect(dto).toMatchObject({ status: 'failed', error: 'Token expired', url: 'https://linkedin.example/p/1', when: '2026-09-15T08:00:00.000Z' });
  });

  it('falls back to a draft with a placeholder account when nothing matches', () => {
    const [unknown] = toPostDtosFromApi([apiPost({ status: 'mystery', targets: [] })], []);

    expect(unknown).toMatchObject({ status: 'draft', platform: 'x', account: 'Account', channelId: '' });
  });
});
