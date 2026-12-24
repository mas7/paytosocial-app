import { useRouter } from 'next/navigation';

import { fireEvent, render, screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';

import { type ComposerAccount, ToastProvider } from '@/components/ds';
import { apiBrowser } from '@/lib/api/browser';
import type { ApiChannel, ApiChannelOptions, ApiPost } from '@/lib/api/contracts';
import { ApiError } from '@/lib/api/errors';

import ComposerClient from './ComposerClient';
import { composerInitialFromPost, toComposerAccounts } from './composer-data';

jest.mock('../../PageHeader', () => ({
  __esModule: true,
  default: ({ title }: { title: string }) => <h1>{title}</h1>,
}));
jest.mock('@/lib/api/browser', () => ({
  apiBrowser: { get: jest.fn(), post: jest.fn(), patch: jest.fn(), upload: jest.fn() },
}));
const api = apiBrowser as jest.Mocked<typeof apiBrowser>;

const push = jest.fn();
const back = jest.fn();
const accounts: ComposerAccount[] = [
  { id: 'account-x', platform: 'x', handle: '@acme', sub: 'Profile', health: 'ok', initials: 'AC' },
  { id: 'account-tt', platform: 'tt', handle: '@studio', sub: 'Disconnected', health: 'down', initials: 'ST' },
  { id: 'account-tt2', platform: 'tt', handle: '@clips', sub: 'Creator', health: 'ok', initials: 'CL' },
  { id: 'account-fb', platform: 'fb', handle: 'Acme Cafe', sub: 'Page', health: 'ok', initials: 'AF' },
  { id: 'account-pi', platform: 'pi', handle: '@acme.pins', sub: 'Profile', health: 'ok', initials: 'AP' },
  { id: 'account-yt', platform: 'yt', handle: '@acmetv', sub: 'Channel', health: 'ok', initials: 'AV' },
  { id: 'account-ig', platform: 'ig', handle: '@acme.ig', sub: 'Business account', health: 'ok', initials: 'AG' },
];
const base = '/api/v1/workspaces/ws-1';

const BOARDS: ApiChannelOptions = { name: 'boards', available: true, reason: null, options: [{ value: 'board-1', label: 'Recipes' }] };
const SECTIONS: ApiChannelOptions = { name: 'sections', available: true, reason: null, options: [{ value: 'sec-1', label: 'Sourdough' }] };
const CREATOR: ApiChannelOptions = {
  name: 'creator_info',
  available: true,
  reason: null,
  options: [{ value: 'FOLLOWER_OF_CREATOR', label: 'Followers' }, { value: 'SELF_ONLY', label: 'Only me' }],
  creator: { nickname: 'Clips', username: 'clips', avatar_url: null, max_video_post_duration_sec: 600 },
  interactions: { comment_disabled: true, duet_disabled: false, stitch_disabled: false },
};
const optionsUrl = (channelId: string, name: string) => `${base}/channels/${channelId}/options/${name}`;
const optionCalls = (channelId: string, name: string) => api.get.mock.calls.filter(([url]) => url.startsWith(optionsUrl(channelId, name)));
const VIDEO = [{ id: 'm1', url: 'https://cdn.test/a.mp4', video: true }];

function renderComposer(overrides: Partial<React.ComponentProps<typeof ComposerClient>> = {}) {
  return render(
    <ToastProvider>
      <ComposerClient workspaceId="ws-1" accounts={accounts} templates={[]} scheduled={{}} initial={{}} {...overrides} />
    </ToastProvider>
  );
}

beforeAll(() => {
  Element.prototype.scrollIntoView = jest.fn();
});

beforeEach(() => {
  jest.clearAllMocks();
  (useRouter as jest.Mock).mockReturnValue({ push, back });
  URL.createObjectURL = jest.fn(() => 'blob:upload');
  api.post.mockResolvedValue({ success: true, data: { id: 'post-1' } });
  api.patch.mockResolvedValue({ success: true, data: { id: 'post-3' } });
  api.get.mockImplementation(async (url: string) => {
    if (url.endsWith('/options/boards')) return { success: true, data: BOARDS };
    if (url.includes('/options/sections?board_id=board-1')) return { success: true, data: SECTIONS };
    if (url.endsWith('/options/creator_info')) return { success: true, data: CREATOR };
    throw new Error(`Unexpected GET ${url}`);
  });
});

it('enforces account health and the strictest character limit', async () => {
  renderComposer();

  expect(screen.getByRole('checkbox', { name: /@studio on TikTok, disconnected/ })).toHaveAttribute('aria-disabled', 'true');
  await userEvent.type(screen.getByLabelText('Post content'), 'x'.repeat(281));
  expect(screen.getByRole('alert')).toHaveTextContent('1 characters over the X limit');
  expect(screen.getByRole('button', { name: /Publish now/ })).toBeDisabled();
});

it('saves drafts and schedules posts to every selected account', async () => {
  const first = renderComposer();
  await userEvent.type(screen.getByLabelText('Post content'), 'Draft copy');
  await userEvent.click(screen.getByRole('button', { name: 'Save draft' }));
  await waitFor(() => expect(push).toHaveBeenCalledWith('/dashboard/posts'));
  expect(api.post).toHaveBeenLastCalledWith(`${base}/posts`, {
    content: 'Draft copy',
    targets: [{ channel_id: 'account-x' }],
    media_urls: [],
    scheduled_for: null,
  });

  first.unmount();
  renderComposer({ initial: { text: 'Scheduled copy', accountIds: ['account-x', 'account-fb'] } });
  await userEvent.click(screen.getByText('Schedule', { selector: 'span' }));
  await userEvent.click(screen.getByRole('button', { name: /^Schedule/ }));
  await waitFor(() => expect(push).toHaveBeenCalledTimes(2));
  const body = api.post.mock.calls.at(-1)![1] as { targets: unknown; scheduled_for: string };
  expect(body.targets).toEqual([{ channel_id: 'account-x' }, { channel_id: 'account-fb' }]);
  expect(Date.parse(body.scheduled_for)).toBeGreaterThan(Date.now() + 5 * 60 * 1000);
});

it('updates an edited post in place', async () => {
  renderComposer({ editId: 'post-3', initial: { text: 'Updated', accountIds: ['account-x'], scheduledFor: '2099-09-20T09:00:00.000Z' } });

  await userEvent.click(screen.getByRole('button', { name: /Save changes/ }));

  await waitFor(() => expect(api.patch).toHaveBeenCalled());
  expect(api.patch).toHaveBeenCalledWith(`${base}/posts/post-3`, expect.objectContaining({ content: 'Updated', scheduled_for: '2099-09-20T09:00:00.000Z' }));
  expect(api.post).not.toHaveBeenCalled();
});

it('creates then queues publishing now, and opens the post', async () => {
  renderComposer({ initial: { text: 'Ship it' } });

  await userEvent.click(screen.getByRole('button', { name: /Publish now/ }));

  await waitFor(() => expect(push).toHaveBeenCalledWith('/dashboard/posts/post-1'));
  expect(api.post.mock.calls.map(([url]) => url)).toEqual([`${base}/posts`, `${base}/posts/post-1/publish`]);
  expect(api.post.mock.calls[0][1]).toMatchObject({ scheduled_for: null });
});

it('retries a failed publish on the post it already saved instead of creating another', async () => {
  api.post
    .mockResolvedValueOnce({ success: true, data: { id: 'post-1' } })
    .mockRejectedValueOnce(new ApiError(402, 'An active subscription or free trial is required.', 'SUBSCRIPTION_REQUIRED', 'billing_error', null, {}))
    .mockResolvedValueOnce({ success: true, data: { id: 'post-1' } });
  api.patch.mockResolvedValueOnce({ success: true, data: { id: 'post-1' } });
  renderComposer({ initial: { text: 'Ship it' } });

  await userEvent.click(screen.getByRole('button', { name: /Publish now/ }));
  expect(await screen.findByRole('alert')).toHaveTextContent('An active subscription or free trial is required.');

  await userEvent.click(screen.getByRole('button', { name: /Publish now/ }));
  await waitFor(() => expect(push).toHaveBeenCalledWith('/dashboard/posts/post-1'));
  expect(api.patch).toHaveBeenCalledWith(`${base}/posts/post-1`, expect.objectContaining({ content: 'Ship it' }));
  expect(api.post.mock.calls.map(([url]) => url)).toEqual([`${base}/posts`, `${base}/posts/post-1/publish`, `${base}/posts/post-1/publish`]);
});

it('shows why the API refused a post, and a plain message when offline', async () => {
  api.post.mockRejectedValueOnce(
    new ApiError(422, 'The given data was invalid.', 'VALIDATION_ERROR', 'validation_error', null, {
      'targets.0.channel_id': ["Facebook isn't available on PayToSocial right now."],
    })
  );
  renderComposer({ initial: { text: 'Hi', accountIds: ['account-fb'] } });
  await userEvent.click(screen.getByRole('button', { name: /Publish now/ }));
  expect(await screen.findByRole('alert')).toHaveTextContent("Facebook isn't available on PayToSocial right now.");

  api.post.mockRejectedValueOnce(ApiError.network());
  await userEvent.click(screen.getByRole('button', { name: /Publish now/ }));
  await waitFor(() => expect(screen.getByRole('alert')).toHaveTextContent('Could not save the post.'));
});

it('sends each channel as a target with only its own platform settings, and no Facebook Page', async () => {
  renderComposer({ initial: { text: 'Clip', accountIds: ['account-tt2', 'account-fb'], media: VIDEO } });

  expect(screen.queryByRole('group', { name: /Facebook settings/ })).not.toBeInTheDocument();
  const tiktok = screen.getByRole('group', { name: /TikTok settings/ });
  await waitFor(() => expect(within(tiktok).getByRole('combobox', { name: 'Who can view' })).toBeEnabled());
  await userEvent.click(within(tiktok).getByRole('combobox', { name: 'Who can view' }));
  await userEvent.click(await screen.findByRole('option', { name: 'Only me' }));
  await userEvent.click(screen.getByRole('button', { name: /Publish now/ }));

  await waitFor(() => expect(api.post).toHaveBeenCalled());
  expect(api.post.mock.calls[0][1]).toMatchObject({ media_urls: ['https://cdn.test/a.mp4'] });
  expect((api.post.mock.calls[0][1] as { targets: unknown }).targets).toEqual([
    { channel_id: 'account-tt2', platform_settings: expect.objectContaining({ privacy_level: 'SELF_ONLY' }) },
    { channel_id: 'account-fb' },
  ]);
  expect(api.get.mock.calls.map(([url]) => url)).toEqual([optionsUrl('account-tt2', 'creator_info')]);
});

it('loads Pinterest boards, and asks for TikTok creator info every time its channel is picked', async () => {
  renderComposer({ initial: { text: 'Hi', accountIds: ['account-pi'] } });

  await waitFor(() => expect(api.get).toHaveBeenCalledWith(optionsUrl('account-pi', 'boards')));
  const tiktok = () => screen.getByRole('checkbox', { name: /@clips on TikTok/ });
  await userEvent.click(tiktok());
  await userEvent.click(tiktok());
  await userEvent.click(tiktok());

  await waitFor(() => expect(optionCalls('account-tt2', 'creator_info')).toHaveLength(2));
});

it('sends the board, section, privacy, TikTok privacy level and post type it was given', async () => {
  renderComposer({ initial: { text: 'Everywhere', accountIds: ['account-tt2', 'account-pi', 'account-yt', 'account-ig'], media: VIDEO } });

  const pinterest = screen.getByRole('group', { name: /Pinterest settings/ });
  await waitFor(() => expect(within(pinterest).getByRole('combobox', { name: 'Board' })).toBeEnabled());
  await userEvent.click(within(pinterest).getByRole('combobox', { name: 'Board' }));
  await userEvent.click(await screen.findByRole('option', { name: 'Recipes' }));
  await waitFor(() => expect(within(pinterest).getByRole('combobox', { name: 'Section' })).toBeEnabled());
  await userEvent.click(within(pinterest).getByRole('combobox', { name: 'Section' }));
  await userEvent.click(await screen.findByRole('option', { name: 'Sourdough' }));
  const tiktok = screen.getByRole('group', { name: /TikTok settings/ });
  await waitFor(() => expect(within(tiktok).getByRole('combobox', { name: 'Who can view' })).toBeEnabled());
  await userEvent.click(within(tiktok).getByRole('combobox', { name: 'Who can view' }));
  await userEvent.click(await screen.findByRole('option', { name: 'Followers' }));
  await userEvent.click(within(screen.getByRole('group', { name: /YouTube settings/ })).getByRole('radio', { name: 'Unlisted' }));
  await userEvent.click(within(screen.getByRole('group', { name: /Instagram settings/ })).getByRole('radio', { name: 'Reel' }));
  await userEvent.click(screen.getByRole('button', { name: 'Save draft' }));

  await waitFor(() => expect(api.post).toHaveBeenCalled());
  expect((api.post.mock.calls[0][1] as { targets: unknown }).targets).toEqual([
    {
      channel_id: 'account-tt2',
      platform_settings: {
        privacy_level: 'FOLLOWER_OF_CREATOR',
        disable_comment: true,
        disable_duet: false,
        disable_stitch: false,
        brand_content_toggle: false,
        brand_organic_toggle: false,
      },
    },
    { channel_id: 'account-pi', platform_settings: { board_id: 'board-1', board_section_id: 'sec-1' } },
    { channel_id: 'account-yt', platform_settings: { privacy: 'unlisted' } },
    { channel_id: 'account-ig', platform_settings: { post_type: 'reel' } },
  ]);
});

it('restores every option of an edited post and saves them again', async () => {
  const targets = [
    { channel_id: 'account-tt2', platform: 'tiktok', platform_settings: { privacy_level: 'FOLLOWER_OF_CREATOR', disable_comment: true, disable_duet: false, disable_stitch: false } },
    { channel_id: 'account-pi', platform: 'pinterest', platform_settings: { board_id: 'board-1', board_section_id: 'sec-1' } },
    { channel_id: 'account-yt', platform: 'youtube', platform_settings: { privacy: 'private' } },
    { channel_id: 'account-ig', platform: 'instagram', platform_settings: { post_type: 'story' } },
  ];
  const post = {
    id: 'post-3',
    content: 'Edit me',
    media_urls: ['https://cdn.test/a.mp4'],
    scheduled_for: '2099-09-20T09:00:00.000Z',
    targets: targets.map((t, i) => ({ id: `t${i}`, status: 'pending', ...t })),
  } as unknown as ApiPost;
  renderComposer({ editId: 'post-3', initial: composerInitialFromPost(post) });

  const pinterest = screen.getByRole('group', { name: /Pinterest settings/ });
  await waitFor(() => expect(within(pinterest).getByRole('combobox', { name: 'Board' })).toHaveTextContent('Recipes'));
  await waitFor(() => expect(within(pinterest).getByRole('combobox', { name: 'Section' })).toHaveTextContent('Sourdough'));
  await waitFor(() => expect(within(screen.getByRole('group', { name: /TikTok settings/ })).getByRole('combobox', { name: 'Who can view' })).toHaveTextContent('Followers'));
  expect(within(screen.getByRole('group', { name: /YouTube settings/ })).getByRole('radio', { name: 'Private' })).toHaveAttribute('aria-checked', 'true');
  expect(within(screen.getByRole('group', { name: /Instagram settings/ })).getByRole('radio', { name: 'Story' })).toHaveAttribute('aria-checked', 'true');

  await userEvent.click(screen.getByRole('button', { name: /Save changes/ }));
  await waitFor(() => expect(api.patch).toHaveBeenCalled());
  const sent = (api.patch.mock.calls[0][1] as { targets: { platform_settings: Record<string, unknown> }[] }).targets.map((t) => t.platform_settings);
  expect(sent[0]).toMatchObject({ privacy_level: 'FOLLOWER_OF_CREATOR', disable_comment: true });
  expect(sent.slice(1)).toEqual([{ board_id: 'board-1', board_section_id: 'sec-1' }, { privacy: 'private' }, { post_type: 'story' }]);
});

it('shows a channel\'s options error inline in its settings', async () => {
  api.get.mockRejectedValueOnce(new ApiError(409, 'The channel must be reconnected before publishing.', 'ACCOUNT_DISCONNECTED', 'conflict_error', null, {}));
  renderComposer({ initial: { text: 'Pin', accountIds: ['account-pi'] } });

  const pinterest = screen.getByRole('group', { name: /Pinterest settings/ });
  expect(await within(pinterest).findByRole('alert')).toHaveTextContent('The channel must be reconnected before publishing.');
  expect(screen.getByRole('button', { name: /Publish now/ })).toBeDisabled();
});

const channel = (overrides: Partial<ApiChannel>): ApiChannel => ({
  id: 'ch-1',
  platform: 'facebook',
  kind: 'page',
  name: 'Corner Bakery',
  handle: 'cornerbakery',
  avatar_url: 'https://cdn.test/bakery.jpg',
  status: 'active',
  health_status: 'healthy',
  token_expires_at: null,
  last_post_at: null,
  scheduled_posts: 0,
  connection: { id: 'conn-1', provider: 'facebook_login', name: 'Dana Rivera', status: 'active' },
  ...overrides,
});

it('lists channels in "Post to" by name, kind and avatar, without Page or organisation pickers', async () => {
  const channels = toComposerAccounts([
    channel({}),
    channel({ id: 'ch-2', platform: 'linkedin', kind: 'organization', name: 'Acme Inc', handle: 'acme', avatar_url: null }),
    channel({ id: 'ch-3', platform: 'linkedin', kind: 'profile', name: 'Dana Rivera', handle: null, avatar_url: null }),
    channel({ id: 'ch-4', platform: 'instagram', kind: 'business_account', name: 'Bakery', handle: 'bakery.ig' }),
    channel({ id: 'ch-5', platform: 'youtube', kind: 'channel', name: 'Bakery TV', handle: '@bakerytv' }),
  ]);
  const { container } = renderComposer({ accounts: channels, initial: { text: 'Fresh bread', accountIds: ['ch-1', 'ch-2'] } });

  const page = screen.getByRole('checkbox', { name: /Corner Bakery on Facebook/ });
  expect(page).toHaveTextContent('Page');
  expect(page.querySelector('img')).toHaveAttribute('src', 'https://cdn.test/bakery.jpg');
  expect(screen.getByRole('checkbox', { name: /Acme Inc on LinkedIn/ })).toHaveTextContent('Company page');
  expect(screen.getByRole('checkbox', { name: /Dana Rivera on LinkedIn/ })).toHaveTextContent('Profile');
  expect(screen.getByRole('checkbox', { name: /@bakery\.ig on Instagram/ })).toHaveTextContent('Business account');
  expect(screen.getByRole('checkbox', { name: /Bakery TV on YouTube/ })).toHaveTextContent('Channel');
  expect(container).not.toHaveTextContent('Publish as Page');
  expect(container).not.toHaveTextContent('Post as');

  await userEvent.click(screen.getByRole('button', { name: 'Save draft' }));
  await waitFor(() => expect(api.post).toHaveBeenCalled());
  expect(api.post.mock.calls[0][1]).toMatchObject({ targets: [{ channel_id: 'ch-1' }, { channel_id: 'ch-2' }] });
  expect(JSON.stringify(api.post.mock.calls[0][1])).not.toContain('page_id');
});

it('uploads media to the workspace and recovers from a failed upload', async () => {
  api.upload.mockResolvedValueOnce({ success: true, data: { files: [{ url: 'https://cdn.test/image.png' }] } });
  const { container } = renderComposer();
  const input = container.querySelector('input[type="file"]')!;

  fireEvent.change(input, { target: { files: [new File(['ok'], 'ok.png', { type: 'image/png' })] } });
  await waitFor(() => expect(api.upload).toHaveBeenCalled());
  const [path, form] = api.upload.mock.calls[0];
  expect(path).toBe(`${base}/media`);
  expect((form as FormData).getAll('files[]')).toHaveLength(1);
  expect(await screen.findByRole('button', { name: 'Remove media' })).toBeVisible();

  api.upload.mockRejectedValueOnce(new ApiError(422, 'Too big', null, null, null, {}));
  fireEvent.change(input, { target: { files: [new File(['bad'], 'bad.png', { type: 'image/png' })] } });
  expect(await screen.findByRole('alert')).toHaveTextContent('Upload failed');
});

it('asks the rewrite endpoint with the selected networks', async () => {
  api.post.mockResolvedValueOnce({ success: true, data: { text: 'Short.' } });
  renderComposer({ initial: { text: 'Long text', accountIds: ['account-x', 'account-fb'] } });

  await userEvent.click(screen.getByRole('button', { name: /AI/ }));
  await userEvent.click(screen.getByRole('button', { name: 'Shorten' }));

  await waitFor(() =>
    expect(api.post).toHaveBeenCalledWith(`${base}/assistant/rewrite`, {
      instruction: 'Shorten',
      text: 'Long text',
      platforms: ['twitter', 'facebook'],
      max_length: 280,
    })
  );
  expect(await screen.findByText('Short.')).toBeVisible();
});

it('keeps reconnection one click away for a disconnected account in the post', async () => {
  renderComposer({ initial: { accountIds: ['account-tt'], text: 'Reconnect me' } });

  await userEvent.click(screen.getByRole('button', { name: 'Reconnect' }));
  expect(push).toHaveBeenCalledWith('/dashboard/accounts');
});
