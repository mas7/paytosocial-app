import { useRouter } from 'next/navigation';

import { render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';

import { DashboardProvider, type DashboardSession } from '@/app/dashboard/DashboardContext';
import HomeClient, { type HomeAccount } from '@/app/dashboard/HomeClient';
import type { PostDto } from '@/app/dashboard/calendar/dto';
import { ToastProvider } from '@/components/ds';
import { apiBrowser } from '@/lib/api/browser';
import { ApiError } from '@/lib/api/errors';

jest.mock('@/app/dashboard/calendar/CalendarClient', () => ({
  __esModule: true,
  default: function MockCalendar() {
    return <div>Calendar</div>;
  },
  useMounted: () => true,
}));

jest.mock('@/lib/api/browser', () => ({ apiBrowser: { post: jest.fn() } }));

const push = jest.fn();
const refresh = jest.fn();
const baseSession: DashboardSession = {
  user: { id: 'user-1', name: 'Tom Merritt', email: 'tom@acme.co', image: null },
  workspace: { id: 'ws-1', name: 'Acme', slug: 'acme', settings: {}, role: 'owner', created_at: '', updated_at: '' },
  workspaces: [],
  role: 'owner',
  trial: { endsAt: '2026-10-31T10:00:00.000Z', daysLeft: 22, active: true },
  subscribed: false,
  plan: null,
  billedTo: null,
  accounts: [],
  unhealthyScheduledPosts: { needsReconnect: 0, lostAccess: 0 },
  postsCount: 0,
  posts: [],
  templates: [],
  notifications: [],
};

const failedPost: PostDto = {
  id: 'post-1',
  content: 'Workshop recap.',
  channelId: 'account-1',
  platform: 'tt',
  status: 'failed',
  when: '2026-09-02T16:00:00.000Z',
  title: 'Workshop recap',
  account: '@acme',
  error: 'TikTok is disconnected',
};

const healthyAccount: HomeAccount = {
  id: 'account-1',
  platform: 'x',
  handle: '@acme',
  health: 'ok',
  scheduled: 0,
};

function renderHome({
  role = 'owner',
  posts = [],
  accounts = [],
  subscribed = false,
}: {
  role?: DashboardSession['role'];
  posts?: PostDto[];
  accounts?: HomeAccount[];
  subscribed?: boolean;
} = {}) {
  const session = {
    ...baseSession,
    role,
    subscribed,
    billedTo: role === 'viewer' ? 'owner@acme.co' : null,
  };
  return render(
    <ToastProvider>
      <DashboardProvider session={session}>
        <HomeClient
          posts={posts}
          accounts={accounts}
        />
      </DashboardProvider>
    </ToastProvider>
  );
}

beforeEach(() => {
  push.mockReset();
  refresh.mockReset();
  (useRouter as jest.Mock).mockReturnValue({ push, refresh });
});

it('shows the two-step setup state and trial for a new owner', () => {
  renderHome();

  expect(screen.getByText('Get set up')).toBeVisible();
  expect(screen.getByText('0 of 2')).toBeVisible();
  expect(screen.getByText('Free trial')).toBeVisible();
  expect(screen.getByText('Then $49/month · everything unlimited')).toBeVisible();
  expect(screen.queryByText(/0\.75|free posts?|payment method/i)).not.toBeInTheDocument();
  expect(screen.getByRole('link', { name: 'New post' })).toHaveAttribute(
    'href',
    '/dashboard/posts/new'
  );
});

it('shows owner plan context without write actions for viewers', () => {
  renderHome({ role: 'viewer', posts: [failedPost], accounts: [healthyAccount] });

  expect(screen.getByText('Covered by the workspace owner')).toBeVisible();
  expect(screen.getByText('owner@acme.co')).toBeVisible();
  expect(screen.queryByRole('link', { name: 'New post' })).not.toBeInTheDocument();
  expect(screen.queryByRole('button', { name: 'Retry' })).not.toBeInTheDocument();
});

it('recovers from a failed retry and refreshes after success', async () => {
  const post = apiBrowser.post as jest.Mock;
  post.mockReset();
  post.mockRejectedValueOnce(new ApiError(422, 'No', null, null, null, {})).mockResolvedValueOnce({ success: true });
  renderHome({ posts: [failedPost], accounts: [healthyAccount] });

  await userEvent.click(screen.getByRole('button', { name: 'Retry' }));
  expect(await screen.findByText("Couldn't publish")).toBeVisible();
  expect(screen.getByRole('button', { name: 'Retry' })).toBeEnabled();

  await userEvent.click(screen.getByRole('button', { name: 'Retry' }));
  expect(post).toHaveBeenLastCalledWith('/api/v1/workspaces/ws-1/posts/post-1/publish');
  expect(refresh).toHaveBeenCalledTimes(1);
});

it('shows the active plan instead of the trial once the owner subscribes', () => {
  renderHome({ subscribed: true });

  expect(screen.queryByText('Free trial')).not.toBeInTheDocument();
  expect(screen.getByText('Subscribed')).toBeVisible();
});
