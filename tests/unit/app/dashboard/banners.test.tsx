import { usePathname } from 'next/navigation';

import { render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';

import Banners from '@/app/dashboard/Banners';
import { DashboardProvider, type DashboardSession, type ShellPlan } from '@/app/dashboard/DashboardContext';
import { ToastProvider } from '@/components/ds';
import { apiBrowser } from '@/lib/api/browser';

jest.mock('@/lib/api/browser', () => ({ apiBrowser: { post: jest.fn().mockResolvedValue(undefined) } }));

const open: ShellPlan = { canPublish: true, blockedReason: null, ownerName: 'Olivia Owner', ownerEmail: 'olivia@example.com' };

function session(overrides: Partial<DashboardSession>): DashboardSession {
  return {
    user: { id: 'u1', name: 'Tom', email: 'tom@example.com', image: null },
    workspace: { id: 'ws-1', name: 'Acme', slug: 'acme', settings: {}, role: 'owner', created_at: '', updated_at: '' },
    workspaces: [],
    role: 'owner',
    trial: { endsAt: '2099-01-01T00:00:00Z', daysLeft: 20, active: true },
    subscribed: false,
    plan: open,
    billedTo: null,
    accounts: [],
    unhealthyScheduledPosts: { needsReconnect: 0, lostAccess: 0 },
    postsCount: 0,
    posts: [],
    templates: [],
    notifications: [],
    ...overrides,
  };
}

function renderBanners(overrides: Partial<DashboardSession>, path = '/dashboard/posts') {
  (usePathname as jest.Mock).mockReturnValue(path);
  return render(
    <ToastProvider>
      <DashboardProvider session={session(overrides)}>
        <Banners />
      </DashboardProvider>
    </ToastProvider>
  );
}

beforeEach(() => jest.clearAllMocks());

it('shows nothing when the workspace can publish and the trial is far from ending', () => {
  renderBanners({});
  expect(screen.queryByText(/Publishing|trial|Verify/)).not.toBeInTheDocument();
});

it('tells an owner whose trial ended to subscribe, on every page', () => {
  renderBanners({
    trial: { endsAt: '2026-10-01T00:00:00Z', daysLeft: 0, active: false },
    plan: { ...open, canPublish: false, blockedReason: 'subscription_required' },
  });

  expect(screen.getByText(/Publishing is paused/)).toBeVisible();
  expect(screen.getByText(/Your free trial has ended/)).toBeVisible();
  expect(screen.getByRole('link', { name: 'Subscribe' })).toHaveAttribute('href', '/dashboard/billing');
});

it('tells a member whose owner lapsed who needs to renew', () => {
  renderBanners({
    role: 'member',
    plan: { ...open, canPublish: false, blockedReason: 'subscription_required' },
  });

  expect(screen.getByText(/Publishing is paused until Olivia Owner \(olivia@example.com\) renews their plan/)).toBeVisible();
  expect(screen.queryByRole('link', { name: 'Subscribe' })).not.toBeInTheDocument();
});

it('lets a trial owner resend the verification email', async () => {
  renderBanners({ plan: { ...open, canPublish: false, blockedReason: 'email_verification_required' } });

  expect(screen.getByText(/Verify your email to start publishing/)).toBeVisible();
  await userEvent.click(screen.getByRole('button', { name: 'Resend email' }));

  expect(apiBrowser.post).toHaveBeenCalledWith('/email/verification-notification');
  expect(await screen.findByText('Verification email sent')).toBeVisible();
});

it('tells members that publishing waits for the owner to verify', () => {
  renderBanners({ role: 'admin', plan: { ...open, canPublish: false, blockedReason: 'email_verification_required' } });

  expect(screen.getByText(/Publishing starts once Olivia Owner verifies their email/)).toBeVisible();
  expect(screen.queryByRole('button', { name: 'Resend email' })).not.toBeInTheDocument();
});

it('warns an owner in the last week of an active trial on home and posts only', () => {
  const ending = { endsAt: '2099-01-01T00:00:00Z', daysLeft: 3, active: true };
  const { unmount } = renderBanners({ trial: ending }, '/dashboard');
  expect(screen.getByText(/Your free trial ends in 3 days/)).toBeVisible();
  unmount();

  renderBanners({ trial: ending }, '/dashboard/calendar');
  expect(screen.queryByText(/Your free trial ends/)).not.toBeInTheDocument();
});

const down = { id: 'c1', platform: 'tt' as const, handle: '@studio', health: 'down' as const, scheduled: 2, needsReconnect: false };

it('warns about scheduled posts going to channels that need reconnecting, except on the accounts pages', () => {
  const { unmount } = renderBanners({ unhealthyScheduledPosts: { needsReconnect: 3, lostAccess: 0 } }, '/dashboard/posts');

  expect(screen.getByText(/3 scheduled posts are going to channels that need reconnecting\./)).toBeVisible();
  expect(screen.getByRole('button', { name: 'Reconnect' })).toBeVisible();
  unmount();

  renderBanners({ unhealthyScheduledPosts: { needsReconnect: 3, lostAccess: 0 } }, '/dashboard/accounts');
  expect(screen.queryByText(/need reconnecting/)).not.toBeInTheDocument();
});

it('warns about one scheduled post going to a channel PayToSocial lost access to', () => {
  renderBanners({ unhealthyScheduledPosts: { needsReconnect: 0, lostAccess: 1 } }, '/dashboard/calendar');

  expect(screen.getByText(/1 scheduled post is going to channels PayToSocial has lost access to\./)).toBeVisible();
  expect(screen.getByRole('button', { name: 'Review' })).toBeVisible();
});

it('hides the Reconnect and Review actions from viewers', () => {
  renderBanners({ role: 'viewer', unhealthyScheduledPosts: { needsReconnect: 2, lostAccess: 1 } });

  expect(screen.getByText(/2 scheduled posts are going to channels that need reconnecting/)).toBeVisible();
  expect(screen.getByText(/1 scheduled post is going to channels PayToSocial has lost access to/)).toBeVisible();
  expect(screen.queryByRole('button', { name: /Reconnect|Review/ })).not.toBeInTheDocument();
});

it('shows the single disconnected alert only when no scheduled post goes to an unhealthy channel', () => {
  const { unmount } = renderBanners({ accounts: [down], unhealthyScheduledPosts: { needsReconnect: 0, lostAccess: 1 } });
  expect(screen.queryByText(/is disconnected/)).not.toBeInTheDocument();
  unmount();

  renderBanners({ accounts: [down] });
  expect(screen.getByText(/@studio is disconnected/)).toBeVisible();
});

it('does not count zero scheduled posts on the disconnected alert', () => {
  renderBanners({ accounts: [{ ...down, scheduled: 0 }] });

  expect(screen.getByText(/@studio is disconnected/)).toBeVisible();
  expect(screen.queryByText(/0 scheduled posts/)).not.toBeInTheDocument();
  expect(screen.getByText(/Reconnect it to publish there again/)).toBeVisible();
});

it('never says a token expires soon for a channel whose login needs reconnecting', () => {
  const { unmount } = renderBanners({ accounts: [{ ...down, health: 'warn', needsReconnect: true }] }, '/dashboard');
  expect(screen.queryByText(/token expires soon/)).not.toBeInTheDocument();
  unmount();

  renderBanners({ accounts: [{ ...down, health: 'warn', needsReconnect: false }] }, '/dashboard');
  expect(screen.getByText(/token expires soon/)).toBeVisible();
});
