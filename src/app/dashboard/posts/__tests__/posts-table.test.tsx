import { useRouter } from 'next/navigation';

import { render, screen, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';

import PostsTable from '@/app/dashboard/posts/PostsTable';
import type { PostRowDto, PostTargetDto } from '@/lib/post-row';

let canPost = true;
const actions = {
  busy: null,
  move: jest.fn(),
  moveMany: jest.fn(),
  remove: jest.fn(),
  removeMany: jest.fn(),
  publish: jest.fn(),
  retry: jest.fn(),
  duplicate: jest.fn(),
  resolve: jest.fn(),
};

jest.mock('@/app/dashboard/DashboardContext', () => ({
  useDashboard: () => ({ canPost }),
}));
jest.mock('@/components/dashboard/usePostActions', () => ({
  usePostActions: () => actions,
}));

const target = (id: string, platform: PostTargetDto['platform'], name: string, status: PostTargetDto['status']): PostTargetDto => ({
  id: `target-${id}-${platform}`,
  accountId: `account-${platform}-${name}`,
  platform,
  accountHandle: name,
  accountName: name,
  username: null,
  avatarUrl: null,
  organization: false,
  status,
  errorMessage: status === 'failed' ? `${name} refused the request.` : null,
  url: status === 'published' ? `https://social.test/${id}` : null,
  publishedAt: null,
  settings: {},
});

const row = (
  id: string,
  status: PostRowDto['status'],
  title: string,
  when: string | null,
  targets: PostTargetDto[],
  extra: Partial<PostRowDto> = {}
): PostRowDto => ({
  id,
  platform: targets[0].platform,
  accountId: targets[0].accountId,
  accountHandle: targets[0].accountHandle,
  title,
  body: `${title}.`,
  status,
  scheduledFor: status === 'published' ? null : when,
  publishedAt: status === 'published' || status === 'partial' ? when : null,
  createdAt: '2026-10-01T08:00:00.000Z',
  updatedAt: '2026-10-02T08:00:00.000Z',
  errorMessage: targets.find((t) => t.status === 'failed')?.errorMessage ?? null,
  mediaUrls: [],
  platformPostUrl: targets.find((t) => t.url)?.url ?? null,
  targets,
  createdBy: { id: 'u1', name: 'Sara Malik', image: null },
  ...extra,
});

const posts = [
  row('pub', 'published', 'September changelog', '2026-09-01T06:00:00.000Z', [target('pub', 'x', '@acme', 'published'), target('pub', 'fb', 'Acme Page', 'published')], { createdAt: '2026-08-30T08:00:00.000Z' }),
  row('soon', 'scheduled', 'Fresh sourdough', '2026-10-21T07:00:00.000Z', [target('soon', 'ig', '@acme', 'pending')], { createdAt: '2026-10-15T08:00:00.000Z' }),
  row('later', 'scheduled', 'Month-end recap', '2026-10-30T09:00:00.000Z', [target('later', 'li', 'Acme Inc', 'pending')], { createdBy: null, createdAt: '2026-10-12T08:00:00.000Z' }),
  row('draft', 'draft', 'Autumn menu idea', null, [target('draft', 'ig', '@acme', 'pending')], { createdAt: '2026-10-11T08:00:00.000Z' }),
  row('part', 'partial', 'Ninety days of posting', '2026-10-10T09:00:00.000Z', [target('part', 'x', '@acme', 'published'), target('part', 'li', 'Acme Inc', 'failed')], { createdAt: '2026-10-05T08:00:00.000Z' }),
];

const push = jest.fn();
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
  (useRouter as jest.Mock).mockReturnValue({ push, refresh: jest.fn() });
});

/** Post titles in the order the table shows them. */
const titles = () => within(screen.getByRole('table')).queryAllByRole('link').map((a) => a.textContent);
const rowOf = (title: string) => screen.getByRole('link', { name: title }).closest('tr') as HTMLElement;

it('lists the newest posts first', () => {
  render(<PostsTable posts={posts} />);

  expect(titles()).toEqual(['Fresh sourdough', 'Month-end recap', 'Autumn menu idea', 'Ninety days of posting', 'September changelog']);
  for (const header of ['Post', 'Channels', 'Created by', 'Created at', 'Scheduled at', 'Status']) {
    expect(screen.getByRole('columnheader', { name: header })).toBeVisible();
  }
});

it('says why a post failed and how many channels failed, in its row', () => {
  render(<PostsTable posts={posts} />);
  const failed = rowOf('Ninety days of posting');

  expect(within(failed).getByText('LinkedIn: Acme Inc refused the request.')).toBeVisible();
  expect(within(failed).getByText('1 of 2 failed')).toBeVisible();
  expect(within(failed).getByText('Sara')).toBeVisible();
  expect(within(rowOf('Autumn menu idea')).getByText('Not scheduled')).toBeVisible();
  expect(within(rowOf('Month-end recap')).getByText('Former member')).toBeVisible();
});

it('opens the post page from anywhere on its row', async () => {
  render(<PostsTable posts={posts} />);

  expect(screen.getByRole('link', { name: 'Fresh sourdough' })).toHaveAttribute('href', '/dashboard/posts/soon');
  await userEvent.click(within(rowOf('Fresh sourdough')).getByText('Scheduled'));
  expect(push).toHaveBeenCalledWith('/dashboard/posts/soon');
});

it('searches text and channel names, and filters by status and channel with counts', async () => {
  render(<PostsTable posts={posts} />);

  await userEvent.type(screen.getByLabelText('Search posts'), 'acme inc');
  expect(titles()).toEqual(['Month-end recap', 'Ninety days of posting']);
  await userEvent.clear(screen.getByLabelText('Search posts'));

  await userEvent.click(screen.getByRole('button', { name: 'Status' }));
  await userEvent.click(screen.getByRole('menuitemcheckbox', { name: 'Scheduled 2' }));
  await userEvent.keyboard('{Escape}');
  expect(titles()).toEqual(['Fresh sourdough', 'Month-end recap']);

  await userEvent.click(screen.getByRole('button', { name: 'Channels' }));
  await userEvent.click(screen.getByRole('menuitemcheckbox', { name: 'Acme Inc LinkedIn 1' }));
  await userEvent.keyboard('{Escape}');
  expect(titles()).toEqual(['Month-end recap']);

  await userEvent.click(screen.getByRole('button', { name: 'Remove the status filter' }));
  expect(titles()).toEqual(['Month-end recap', 'Ninety days of posting']);

  await userEvent.click(screen.getByRole('button', { name: 'Clear all' }));
  expect(titles()).toHaveLength(5);
});

it('starts from the status in the link', () => {
  render(<PostsTable posts={posts} initialStatus="published" />);

  expect(titles()).toEqual(['September changelog']);
});

it('says nothing matches and offers to clear the filters', async () => {
  render(<PostsTable posts={posts} />);

  await userEvent.type(screen.getByLabelText('Search posts'), 'zzz');
  expect(screen.getByText('No posts match')).toBeVisible();
  await userEvent.click(screen.getByRole('button', { name: 'clear the filters' }));
  expect(titles()).toHaveLength(5);
});

it('turns the toolbar into actions for the selected posts', async () => {
  render(<PostsTable posts={posts} />);

  await userEvent.click(screen.getByRole('checkbox', { name: 'Select Fresh sourdough' }));
  await userEvent.click(screen.getByRole('checkbox', { name: 'Select Month-end recap' }));
  expect(screen.getByText('2 selected')).toBeVisible();
  expect(screen.queryByLabelText('Search posts')).not.toBeInTheDocument();

  await userEvent.click(screen.getByRole('button', { name: 'Move +1 week' }));
  expect(actions.moveMany).toHaveBeenCalledWith([posts[1], posts[2]], 7);

  actions.removeMany.mockResolvedValue(true);
  await userEvent.click(screen.getByRole('button', { name: 'Delete' }));
  const confirm = screen.getByRole('dialog', { name: 'Delete 2 posts?' });
  await userEvent.click(within(confirm).getByRole('button', { name: 'Delete' }));
  expect(actions.removeMany).toHaveBeenCalledWith([posts[1], posts[2]]);

  await userEvent.click(screen.getByRole('checkbox', { name: 'Select all' }));
  expect(screen.getByText('5 selected')).toBeVisible();
  await userEvent.click(screen.getByRole('button', { name: 'Cancel' }));
  expect(screen.getByLabelText('Search posts')).toBeVisible();
});

it('keeps every action in the row menu, fitted to the post', async () => {
  const open = jest.spyOn(window, 'open').mockImplementation(() => null);
  render(<PostsTable posts={posts} />);

  await userEvent.click(screen.getByRole('button', { name: 'More actions for Ninety days of posting' }));
  expect(screen.getAllByRole('menuitem').map((m) => m.textContent)).toEqual(['Retry LinkedIn', 'View on X', 'Open details', 'Duplicate']);
  await userEvent.click(screen.getByRole('menuitem', { name: 'Retry LinkedIn' }));
  expect(actions.retry).toHaveBeenCalledWith(posts[4], [posts[4].targets[1]]);

  await userEvent.click(screen.getByRole('button', { name: 'More actions for September changelog' }));
  await userEvent.click(screen.getByRole('menuitem', { name: 'View on Facebook' }));
  expect(open).toHaveBeenCalledWith('https://social.test/pub', '_blank', 'noopener,noreferrer');

  await userEvent.click(screen.getByRole('button', { name: 'More actions for Fresh sourdough' }));
  expect(screen.getAllByRole('menuitem').map((m) => m.textContent)).toEqual(['Edit', 'Move to tomorrow', 'Open details', 'Duplicate', 'Delete']);
  await userEvent.click(screen.getByRole('menuitem', { name: 'Edit' }));
  expect(push).toHaveBeenCalledWith('/dashboard/posts/new?edit=soon');
  expect(actions.move).not.toHaveBeenCalled();

  await userEvent.click(screen.getByRole('button', { name: 'More actions for Autumn menu idea' }));
  expect(screen.getAllByRole('menuitem')[0]).toHaveTextContent('Schedule…');
  open.mockRestore();
});

it('lets viewers read the list without selecting or changing posts', () => {
  canPost = false;
  render(<PostsTable posts={posts} />);

  expect(screen.queryByRole('checkbox')).not.toBeInTheDocument();
  expect(screen.queryByRole('button', { name: /More actions/ })).not.toBeInTheDocument();
});
