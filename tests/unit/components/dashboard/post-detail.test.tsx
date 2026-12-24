import { useRouter } from 'next/navigation';

import { render as rtlRender, screen, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';

import PostDetail from '@/app/dashboard/posts/[id]/PostDetail';
import { ToastProvider } from '@/components/ds';
import type { PostRowDto, PostTargetDto } from '@/lib/post-row';

const actions = {
  busy: null as string | null,
  move: jest.fn(),
  moveMany: jest.fn(),
  remove: jest.fn(),
  removeMany: jest.fn(),
  publish: jest.fn(),
  retry: jest.fn(),
  duplicate: jest.fn(),
  resolve: jest.fn(),
};
let canPost = true;
jest.mock('@/app/dashboard/DashboardContext', () => ({ useDashboard: () => ({ canPost }) }));
jest.mock('@/components/dashboard/usePostActions', () => ({ usePostActions: () => actions }));

const target = (overrides: Partial<PostTargetDto>): PostTargetDto => ({
  id: 't-x',
  accountId: 'a-x',
  platform: 'x',
  accountHandle: '@acme',
  accountName: 'Acme',
  username: 'acme',
  avatarUrl: null,
  organization: false,
  status: 'published',
  errorMessage: null,
  url: 'https://x.test/1',
  publishedAt: '2026-10-20T09:01:00Z',
  settings: {},
  ...overrides,
});

const post = (overrides: Partial<PostRowDto>): PostRowDto => ({
  id: 'p1',
  platform: 'x',
  accountId: 'a-x',
  accountHandle: '@acme',
  title: 'Launch notes',
  body: 'Launch notes\n\nEverything we shipped this week. #launchweek',
  status: 'scheduled',
  scheduledFor: '2026-10-20T09:00:00Z',
  publishedAt: null,
  createdAt: '2026-10-01T09:00:00Z',
  updatedAt: '2026-10-20T09:02:00Z',
  errorMessage: null,
  mediaUrls: [],
  platformPostUrl: null,
  targets: [target({ status: 'pending', url: null, publishedAt: null })],
  createdBy: { id: 'u1', name: 'Sara Malik', image: null },
  ...overrides,
});

const partial = post({
  status: 'partial',
  publishedAt: '2026-10-20T09:01:00Z',
  errorMessage: 'Token expired',
  platformPostUrl: 'https://x.test/1',
  targets: [
    target({}),
    target({ id: 't-li', accountId: 'a-li', platform: 'li', accountHandle: 'Acme Inc', accountName: 'Acme Inc', username: null, organization: true, status: 'failed', errorMessage: 'LinkedIn refused the request.', url: null, publishedAt: null }),
    target({ id: 't-ig', accountId: 'a-ig', platform: 'ig', accountHandle: '@acme', accountName: '@acme', status: 'failed', errorMessage: 'Instagram couldn’t download the image.', url: null, publishedAt: null }),
    target({ id: 't-tt', accountId: 'a-tt', platform: 'tt', accountHandle: '@acme.tt', accountName: '@acme.tt', status: 'reconciliation_required', errorMessage: 'TikTok did not confirm whether the post went live.', url: null, publishedAt: null }),
  ],
});

const push = jest.fn();
const refresh = jest.fn();
beforeAll(() => {
  HTMLDialogElement.prototype.showModal = function showModal() {
    this.setAttribute('open', '');
  };
  HTMLDialogElement.prototype.close = function close() {
    this.removeAttribute('open');
  };
});

beforeEach(() => {
  canPost = true;
  jest.clearAllMocks();
  (useRouter as jest.Mock).mockReturnValue({ push, refresh });
});

const render = (ui: React.ReactElement) => rtlRender(<ToastProvider>{ui}</ToastProvider>);
const fact = (label: string) => screen.getByText(label, { selector: 'dt' }).nextElementSibling as HTMLElement;
const channels = () => within(screen.getByRole('region', { name: 'Channels' }));
const pick = (name: string) => channels().getByRole('button', { name: `Preview on ${name}` });
const channelRowOnly = () => within(screen.getByRole('region', { name: 'Channels' })).getByRole('listitem');
const channelRow = (name: string) => pick(name).closest('li') as HTMLElement;

it('states who made the post, when, and how it went', () => {
  render(<PostDetail post={partial} />);

  expect(screen.getByRole('heading', { level: 1, name: 'Launch notes' })).toBeVisible();
  expect(fact('Created at')).toBeVisible();
  expect(fact('Status')).toHaveTextContent('2 of 4 failed');
  expect(fact('Created by')).toHaveTextContent('Sara Malik');
  expect(screen.getByRole('link', { name: 'Posts' })).toHaveAttribute('href', '/dashboard/posts');
});

it('lists every channel with its own outcome and reason', () => {
  render(<PostDetail post={partial} />);

  expect(within(channelRow('X, Acme')).getByText('Published')).toBeVisible();
  expect(within(channelRow('X, Acme')).getByRole('link', { name: 'View on X' })).toHaveAttribute('href', 'https://x.test/1');
  expect(within(channelRow('LinkedIn, Acme Inc')).getByText('LinkedIn refused the request.')).toBeVisible();
  expect(within(channelRow('TikTok, @acme.tt')).getByText('Needs review')).toBeVisible();
});

it('retries every failed channel from the header, or one channel on its own', async () => {
  render(<PostDetail post={partial} />);

  await userEvent.click(screen.getByRole('button', { name: 'Retry 2 failed' }));
  expect(actions.retry).toHaveBeenCalledWith(partial, [partial.targets[1], partial.targets[2]]);

  await userEvent.click(within(channelRow('Instagram, @acme')).getByRole('button', { name: 'Retry Instagram' }));
  expect(actions.retry).toHaveBeenLastCalledWith(partial, [partial.targets[2]]);
});

it('titles the page with the whole first line, not the shortened one the list uses', () => {
  const long = 'Fresh sourdough drops at 7am tomorrow. First 20 loaves come with a jar of our fig jam.';
  render(<PostDetail post={post({ title: `${long.slice(0, 59)}…`, body: `${long}\n\nSee you at the counter.` })} />);

  expect(screen.getByRole('heading', { level: 1, name: long })).toBeVisible();
});

it('names the one failed channel when it is the only one', () => {
  render(<PostDetail post={post({ status: 'partial', targets: [target({}), target({ id: 't-li', platform: 'li', status: 'failed', url: null })] })} />);

  expect(screen.getByRole('button', { name: 'Retry LinkedIn' })).toBeVisible();
  expect(within(screen.getByRole('region', { name: 'Channels' })).queryAllByRole('button', { name: /^Retry/ })).toHaveLength(0);
});

it('lets a poster settle an unknown outcome on that channel', async () => {
  render(<PostDetail post={partial} />);

  await userEvent.click(within(channelRow('TikTok, @acme.tt')).getByRole('button', { name: 'It went live' }));
  expect(actions.resolve).toHaveBeenCalledWith(partial, partial.targets[3], 'published');
  await userEvent.click(within(channelRow('TikTok, @acme.tt')).getByRole('button', { name: "It didn't" }));
  expect(actions.resolve).toHaveBeenLastCalledWith(partial, partial.targets[3], 'not_published');
});

it('previews the post on the channel picked, from the list or the arrows', async () => {
  render(<PostDetail post={partial} />);
  const preview = within(screen.getByRole('region', { name: 'Preview' }));

  expect(preview.getByText('1 of 4')).toBeVisible();
  await userEvent.click(pick('LinkedIn, Acme Inc'));
  expect(pick('LinkedIn, Acme Inc')).toHaveAttribute('aria-pressed', 'true');
  expect(preview.getByText('2 of 4')).toBeVisible();
  expect(preview.getByText(/of 3,000 characters/)).toBeVisible();

  await userEvent.click(preview.getByRole('button', { name: 'Next channel' }));
  expect(preview.getByText('3 of 4')).toBeVisible();
  expect(preview.getByText(/of 2,200 characters/)).toBeVisible();
});

it('offers edit, a move and delete on a scheduled post, and leaves the list after deleting', async () => {
  actions.remove.mockResolvedValue(true);
  render(<PostDetail post={post({})} />);

  await userEvent.click(screen.getByRole('button', { name: 'Edit' }));
  expect(push).toHaveBeenCalledWith('/dashboard/posts/new?edit=p1');

  await userEvent.click(screen.getByRole('button', { name: 'More actions' }));
  expect(screen.getAllByRole('menuitem').map((m) => m.textContent)).toEqual(['Move to tomorrow', 'Duplicate', 'Copy link', 'Delete']);
  await userEvent.click(screen.getByRole('menuitem', { name: 'Delete' }));
  await userEvent.click(within(screen.getByRole('dialog', { name: 'Delete this post?' })).getByRole('button', { name: 'Delete' }));
  expect(actions.remove).toHaveBeenCalled();
  expect(push).toHaveBeenLastCalledWith('/dashboard/posts');
});

it('has no main action on a published post, and links each live channel', async () => {
  render(<PostDetail post={post({ status: 'published', publishedAt: '2026-10-20T09:01:00Z', targets: [target({})] })} />);

  expect(screen.queryByRole('button', { name: /Retry|Edit|Schedule/ })).not.toBeInTheDocument();
  await userEvent.click(screen.getByRole('button', { name: 'More actions' }));
  expect(screen.getAllByRole('menuitem').map((m) => m.textContent)).toEqual(['View on X', 'Duplicate', 'Copy link']);
});

it('shows viewers the post without anything that changes it', () => {
  canPost = false;
  render(<PostDetail post={partial} />);

  expect(screen.queryByRole('button', { name: /Retry|It went live|More actions/ })).not.toBeInTheDocument();
});

it('keeps itself up to date while a channel is still publishing, and stops once it settles', () => {
  jest.useFakeTimers();
  const publishing = post({ status: 'publishing', targets: [target({ status: 'processing', url: null, publishedAt: null })] });
  const { rerender } = render(<PostDetail post={publishing} />);

  expect(within(channelRowOnly()).getByText('Processing')).toBeVisible();
  expect(screen.getByText('X is still processing the post. This page updates on its own.')).toBeVisible();
  jest.advanceTimersByTime(5000);
  expect(refresh).toHaveBeenCalledTimes(1);

  rerender(
    <ToastProvider>
      <PostDetail post={post({ status: 'published', publishedAt: '2026-10-20T09:01:00Z', targets: [target({})] })} />
    </ToastProvider>
  );
  jest.advanceTimersByTime(15000);
  expect(refresh).toHaveBeenCalledTimes(1);
  jest.useRealTimers();
});

it('does not refresh a post that has nothing in flight', () => {
  jest.useFakeTimers();
  render(<PostDetail post={post({})} />);

  jest.advanceTimersByTime(15000);
  expect(refresh).not.toHaveBeenCalled();
  jest.useRealTimers();
});
