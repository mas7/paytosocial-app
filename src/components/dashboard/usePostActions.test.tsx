import { useRouter } from 'next/navigation';

import { act, renderHook } from '@testing-library/react';

import { usePostActions } from '@/components/dashboard/usePostActions';
import { apiBrowser } from '@/lib/api/browser';
import { ApiError } from '@/lib/api/errors';
import type { PostRowDto, PostTargetDto } from '@/lib/post-row';

const toast = jest.fn();
jest.mock('@/app/dashboard/DashboardContext', () => ({
  useDashboard: () => ({ workspace: { id: 'ws-1' } }),
}));
jest.mock('@/components/ds', () => ({ useToast: () => toast }));
jest.mock('@/lib/api/browser', () => ({
  apiBrowser: { post: jest.fn(), patch: jest.fn(), delete: jest.fn() },
}));
const api = apiBrowser as jest.Mocked<typeof apiBrowser>;
const base = '/api/v1/workspaces/ws-1';

const refresh = jest.fn();
const target = (overrides: Partial<PostTargetDto>): PostTargetDto => ({
  id: 'target-1',
  accountId: 'account-1',
  platform: 'x',
  accountHandle: '@acme',
  accountName: 'Acme',
  username: 'acme',
  avatarUrl: null,
  organization: false,
  status: 'failed',
  errorMessage: 'Network error',
  url: null,
  publishedAt: null,
  settings: {},
  ...overrides,
});
const post: PostRowDto = {
  id: 'post-1',
  platform: 'x',
  accountId: 'account-1',
  accountHandle: '@acme',
  title: 'Launch notes',
  body: 'Launch notes.',
  status: 'failed',
  scheduledFor: '2099-09-16T08:00:00.000Z',
  publishedAt: null,
  createdAt: '2026-09-14T08:00:00.000Z',
  updatedAt: '2026-09-16T08:00:00.000Z',
  errorMessage: 'Network error',
  mediaUrls: ['https://cdn.test/a.png'],
  platformPostUrl: null,
  targets: [target({}), target({ id: 'target-2', accountId: 'account-2', platform: 'tt', settings: { privacy_level: 'SELF_ONLY' } })],
  createdBy: null,
};

beforeEach(() => {
  jest.clearAllMocks();
  (useRouter as jest.Mock).mockReturnValue({ refresh });
  api.post.mockResolvedValue({ success: true, data: { id: 'post-2' } });
  api.patch.mockResolvedValue({ success: true });
  api.delete.mockResolvedValue(undefined);
});

it('queues publishing and says so instead of claiming it is live', async () => {
  const { result } = renderHook(() => usePostActions());

  await act(() => result.current.publish(post));

  expect(api.post).toHaveBeenCalledWith(`${base}/posts/post-1/publish`);
  expect(toast).toHaveBeenCalledWith(expect.objectContaining({ tone: 'success', title: 'Publishing' }));
  expect(refresh).toHaveBeenCalledTimes(1);
});

it('retries only the failed channels it is given', async () => {
  const { result } = renderHook(() => usePostActions());

  await act(() => result.current.retry(post, [post.targets[1]]));

  expect(api.post).toHaveBeenCalledWith(`${base}/posts/post-1/publish`, { target_ids: ['target-2'] });
  expect(toast).toHaveBeenCalledWith(expect.objectContaining({ tone: 'success', title: 'Retrying TikTok' }));
});

it('moves a post by changing only its schedule', async () => {
  const { result } = renderHook(() => usePostActions());

  await act(() => result.current.move(post, 1));

  expect(api.patch).toHaveBeenCalledWith(`${base}/posts/post-1`, { scheduled_for: '2099-09-17T08:00:00.000Z' });
});

it('deletes one post or several in one request', async () => {
  const { result } = renderHook(() => usePostActions());

  await act(() => result.current.remove(post));
  expect(api.delete).toHaveBeenCalledWith(`${base}/posts/post-1`);

  await act(() => result.current.removeMany([post, { ...post, id: 'post-9' }, { ...post, id: 'post-live', status: 'published' }]));
  expect(api.post).toHaveBeenCalledWith(`${base}/posts/bulk-delete`, { post_ids: ['post-1', 'post-9'] });
});

it('duplicates to the same accounts with their settings, a week later', async () => {
  const { result } = renderHook(() => usePostActions());

  await act(() => result.current.duplicate(post));

  expect(api.post).toHaveBeenCalledWith(`${base}/posts`, {
    content: 'Launch notes.',
    media_urls: ['https://cdn.test/a.png'],
    targets: [
      { channel_id: 'account-1' },
      { channel_id: 'account-2', platform_settings: { privacy_level: 'SELF_ONLY' } },
    ],
    scheduled_for: '2099-09-23T08:00:00.000Z',
  });
});

it('settles an unknown outcome with what the person saw', async () => {
  const { result } = renderHook(() => usePostActions());

  await act(() => result.current.resolve(post, target({ status: 'reconciliation_required' }), 'published'));

  expect(api.post).toHaveBeenCalledWith(`${base}/publishing-targets/target-1/resolve`, { outcome: 'published' });
  expect(refresh).toHaveBeenCalled();
});

it('recovers after a delete failure and shows the API reason', async () => {
  api.delete.mockRejectedValue(new ApiError(409, 'Cannot delete a post with status [publishing].', null, 'conflict_error', null, {}));
  const { result } = renderHook(() => usePostActions());

  let removed: boolean | undefined;
  await act(async () => {
    removed = await result.current.remove(post);
  });

  expect(removed).toBe(false);
  expect(result.current.busy).toBeNull();
  expect(toast).toHaveBeenCalledWith(
    expect.objectContaining({ tone: 'error', title: "Couldn't delete", description: 'Cannot delete a post with status [publishing].' })
  );
  expect(refresh).not.toHaveBeenCalled();
});
