import type { ReactNode } from 'react';

import { useRouter } from 'next/navigation';

import { render, screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';

import { apiBrowser } from '@/lib/api/browser';

import CalendarClient from '../CalendarClient';
import type { PostDto } from '../dto';

let canPost = true;
const toast = jest.fn();
interface MockCalendarProps {
  posts: { date: Date }[];
  canPost: boolean;
  platformFilter: boolean;
  onSelect?: (id: string) => void;
  onCreate?: (date: Date) => void;
  onMove?: (id: string, date: Date) => void;
}

jest.mock('../../DashboardContext', () => ({
  useDashboard: () => ({ canPost, workspace: { id: 'ws-1' } }),
}));
jest.mock('@/lib/api/browser', () => ({ apiBrowser: { patch: jest.fn() } }));
const patch = apiBrowser.patch as jest.Mock;
jest.mock('@/components/ds', () => ({
  Calendar: ({
    posts,
    canPost: writable,
    platformFilter,
    onSelect,
    onCreate,
    onMove,
  }: MockCalendarProps) => (
    <div>
      <span data-testid="when">{posts[0]?.date.toISOString()}</span>
      <span>{platformFilter ? 'Platform filters' : 'No platform filters'}</span>
      <span>{writable ? 'Writable' : 'Read only'}</span>
      <button onClick={() => onSelect?.('post-1')}>Open post</button>
      <button onClick={() => onCreate?.(new Date('2099-09-20T00:00:00'))}>Create day</button>
      {onMove && (
        <button onClick={() => onMove('post-1', new Date('2099-09-21T00:00:00'))}>Move post</button>
      )}
    </div>
  ),
  Modal: ({ open, children }: { open: boolean; children: ReactNode }) =>
    open ? <div role="dialog">{children}</div> : null,
  PlatformIcon: () => null,
  Skeleton: () => <div>Loading</div>,
  useToast: () => toast,
}));

const push = jest.fn();
const refresh = jest.fn();
const post: PostDto = {
  id: 'post-1',
  content: 'Launch notes',
  channelId: 'account-1',
  platform: 'x',
  status: 'scheduled',
  when: '2099-09-16T09:30:00.000Z',
  title: 'Launch notes',
  account: '@acme',
};

beforeEach(() => {
  jest.clearAllMocks();
  canPost = true;
  (useRouter as jest.Mock).mockReturnValue({ push, refresh });
});

it('opens details and carries an empty-day time into the composer', async () => {
  render(<CalendarClient posts={[post]} />);

  expect(screen.getByText('Platform filters')).toBeVisible();
  await userEvent.click(screen.getByRole('button', { name: 'Open post' }));
  expect(push).toHaveBeenCalledWith('/dashboard/posts/post-1');

  await userEvent.click(screen.getByRole('button', { name: 'Create day' }));
  expect(push).toHaveBeenLastCalledWith(
    `/dashboard/posts/new?scheduledFor=${encodeURIComponent(new Date(2099, 8, 20, 9).toISOString())}`
  );
});

it('moves a post by changing only its schedule', async () => {
  patch.mockResolvedValue({ success: true });
  render(<CalendarClient posts={[post]} />);

  await userEvent.click(screen.getByRole('button', { name: 'Move post' }));

  await waitFor(() => expect(refresh).toHaveBeenCalled());
  expect(patch).toHaveBeenCalledWith('/api/v1/workspaces/ws-1/posts/post-1', {
    scheduled_for: new Date(2099, 8, 21, new Date(post.when).getHours(), new Date(post.when).getMinutes()).toISOString(),
  });
});

it('only moves drafts and scheduled posts', async () => {
  render(<CalendarClient posts={[{ ...post, status: 'published' }]} />);

  await userEvent.click(screen.getByRole('button', { name: 'Move post' }));

  expect(patch).not.toHaveBeenCalled();
  expect(toast).toHaveBeenCalledWith(expect.objectContaining({ tone: 'error', title: 'Only drafts and scheduled posts can move' }));
});

it('rolls back a failed reschedule and leaves viewers read-only', async () => {
  patch.mockRejectedValue(new Error('offline'));
  const { rerender } = render(<CalendarClient posts={[post]} />);

  await userEvent.click(screen.getByRole('button', { name: 'Move post' }));
  await waitFor(() =>
    expect(toast).toHaveBeenCalledWith(expect.objectContaining({ tone: 'error' }))
  );
  expect(screen.getByTestId('when')).toHaveTextContent(new Date(2099, 8, 16).toISOString());
  expect(refresh).not.toHaveBeenCalled();

  canPost = false;
  rerender(<CalendarClient posts={[post]} />);
  expect(screen.getByText('Read only')).toBeVisible();
  expect(screen.queryByRole('button', { name: 'Move post' })).not.toBeInTheDocument();
});
