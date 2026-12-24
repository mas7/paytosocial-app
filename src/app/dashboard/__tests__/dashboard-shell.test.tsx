import { usePathname, useRouter } from 'next/navigation';

import { fireEvent, render, screen, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';

import type { DashboardSession } from '@/app/dashboard/DashboardContext';
import DashboardShell from '@/app/dashboard/DashboardShell';
import { routeLabel } from '@/app/dashboard/Topbar';
import { WorkspaceProvider } from '@/contexts/WorkspaceContext';
import { apiBrowser } from '@/lib/api/browser';

jest.mock('next/dynamic', () => () => () => null);
jest.mock(
  '@/components/dashboard/SpotlightSearch',
  () =>
    function MockSpotlightSearch() {
      return <button>Search</button>;
    }
);
jest.mock('@/lib/auth-client', () => ({ authClient: { signOut: jest.fn() } }));
jest.mock('@/lib/api/browser', () => ({
  apiBrowser: { post: jest.fn().mockResolvedValue({}) },
  onSessionEnded: jest.fn(() => () => undefined),
}));

const push = jest.fn();
const workspace = {
  id: 'workspace-1',
  name: 'Acme Studio',
  slug: 'acme-studio',
  role: 'owner' as const,
  settings: { color: '#1d4ed8' },
  created_at: '2026-09-01T08:00:00.000Z',
  updated_at: '2026-09-01T08:00:00.000Z',
};

const sharedWorkspace = { ...workspace, id: 'workspace-2', name: 'Client Co', role: 'member' as const };

const session = (
  role: DashboardSession['role'],
  platformPermissions: string[] = [],
  subscribed = false
): DashboardSession => ({
  user: { id: 'user-1', name: 'Tom Merritt', email: 'tom@acme.co', image: null },
  workspace,
  workspaces: [workspace, sharedWorkspace],
  role,
  trial: { endsAt: '2026-10-31T10:00:00.000Z', daysLeft: 22, active: true },
  subscribed,
  plan: null,
  billedTo: null,
  accounts: [],
  unhealthyScheduledPosts: { needsReconnect: 0, lostAccess: 0 },
  postsCount: 26,
  posts: [],
  templates: [],
  notifications: [
    {
      id: 'notice-1',
      text: 'TikTok disconnected.',
      when: 'Sep 2 · 18:04',
      tone: 'danger',
      href: '/dashboard/accounts',
    },
  ],
  platformPermissions,
});

function renderShell(role: DashboardSession['role'] = 'owner', platformPermissions: string[] = [], subscribed = false) {
  return render(
    <WorkspaceProvider initialWorkspaces={[workspace, sharedWorkspace]} initialActiveWorkspace={workspace}>
      <DashboardShell session={session(role, platformPermissions, subscribed)}>
        <p>Page content</p>
      </DashboardShell>
    </WorkspaceProvider>
  );
}

beforeAll(() => {
  HTMLDialogElement.prototype.showModal = function showModal() {
    this.setAttribute('open', '');
  };
  HTMLDialogElement.prototype.close = function close() {
    this.removeAttribute('open');
  };
});

beforeEach(() => {
  push.mockReset();
  (useRouter as jest.Mock).mockReturnValue({ push, refresh: jest.fn() });
  (usePathname as jest.Mock).mockReturnValue('/dashboard');
});

it('keeps owner-only navigation away from viewers and blocks the composer shortcut', async () => {
  renderShell('viewer');

  expect(screen.queryByRole('link', { name: 'Billing' })).not.toBeInTheDocument();
  expect(screen.queryByRole('link', { name: 'Integrations' })).not.toBeInTheDocument();
  await userEvent.keyboard('n');
  expect(push).not.toHaveBeenCalled();
});

it('shows staff pages only to staff with the matching permission', () => {
  const { unmount } = renderShell('owner');
  expect(screen.queryByRole('link', { name: 'Platform users' })).not.toBeInTheDocument();
  expect(screen.queryByRole('link', { name: 'Operations' })).not.toBeInTheDocument();
  unmount();

  const second = renderShell('owner', ['platform.users.view']);
  expect(screen.getByRole('link', { name: 'Platform users' })).toHaveAttribute('href', '/dashboard/admin/users');
  expect(screen.queryByRole('link', { name: 'Operations' })).not.toBeInTheDocument();
  second.unmount();

  const third = renderShell('owner', ['platform.operations.view']);
  expect(screen.getByRole('link', { name: 'Operations' })).toHaveAttribute('href', '/dashboard/admin/operations');
  expect(screen.queryByRole('link', { name: 'Platform users' })).not.toBeInTheDocument();
  expect(screen.queryByRole('link', { name: 'Networks' })).not.toBeInTheDocument();
  third.unmount();

  renderShell('owner', ['platform.settings.manage']);
  expect(screen.getByRole('link', { name: 'Networks' })).toHaveAttribute('href', '/dashboard/admin/platforms');
});

it('opens keyboard shortcuts and routes eligible users to the composer', async () => {
  renderShell();

  await userEvent.keyboard('?');
  const dialog = screen.getByRole('dialog', { name: 'Keyboard shortcuts' });
  expect(dialog).toBeVisible();
  fireEvent(dialog, new Event('cancel', { cancelable: true }));
  expect(dialog).not.toHaveAttribute('open');

  await userEvent.keyboard('n');
  expect(push).toHaveBeenCalledWith('/dashboard/posts/new');
});

it('opens compact navigation and closes it after navigation', async () => {
  renderShell();

  const trigger = screen.getByRole('button', { name: 'Open navigation' });
  expect(trigger).toHaveAttribute('aria-expanded', 'false');
  await userEvent.click(trigger);
  expect(trigger).toHaveAttribute('aria-expanded', 'true');

  const drawer = screen.getByRole('dialog', { name: 'Navigation' });
  await userEvent.click(within(drawer).getByRole('link', { name: 'Posts 26' }));
  expect(trigger).toHaveAttribute('aria-expanded', 'false');
});

it('uses workspace colors and can mark every notification read', async () => {
  renderShell();

  expect(screen.getByTestId('workspace-mark')).toHaveStyle({ background: '#1d4ed8' });
  await userEvent.click(screen.getByRole('button', { name: 'Notifications' }));
  await userEvent.click(screen.getByRole('button', { name: 'Mark all read' }));
  expect(screen.getByText("You're all caught up.")).toBeVisible();
  expect(apiBrowser.post).toHaveBeenCalledWith('/api/v1/me/notifications/read-all');
});

it('labels each workspace with the role the API reports', async () => {
  renderShell();

  await userEvent.click(screen.getByRole('button', { name: /Acme Studio/ }));
  const options = screen.getAllByRole('option');
  expect(within(options[0]).getByText('Owner')).toBeVisible();
  expect(within(options[1]).getByText('Member')).toBeVisible();
});

it('hides the trial countdown once the owner subscribes', () => {
  const { unmount } = renderShell('owner');
  expect(screen.getAllByText('trial days left').length).toBeGreaterThan(0);
  unmount();

  renderShell('owner', [], true);
  expect(screen.queryByText('trial days left')).not.toBeInTheDocument();
});

it('gives staff without a workspace only their staff pages', () => {
  render(
    <WorkspaceProvider initialWorkspaces={[]} initialActiveWorkspace={null}>
      <DashboardShell session={{ ...session('viewer', ['platform.users.view', 'platform.operations.view']), workspace: null, workspaces: [] }}>
        <p>Page content</p>
      </DashboardShell>
    </WorkspaceProvider>
  );
  const nav = screen.getByRole('navigation', { name: 'Dashboard' });

  expect(within(nav).getAllByRole('link').map((l) => l.textContent)).toEqual(expect.arrayContaining(['Platform users', 'Operations']));
  for (const customerPage of ['Home', 'Posts', 'Calendar', 'Accounts', 'Templates', 'Analytics', 'Team', 'Settings']) {
    expect(within(nav).queryByRole('link', { name: customerPage })).not.toBeInTheDocument();
  }
  expect(within(nav).queryByText('Read-only access')).not.toBeInTheDocument();
  expect(within(nav).queryByText(/trial/)).not.toBeInTheDocument();
});

it('names the staff pages in the breadcrumb', () => {
  expect(routeLabel('/dashboard/admin/users')).toBe('Platform users');
  expect(routeLabel('/dashboard/admin/operations')).toBe('Operations');
  expect(routeLabel('/dashboard/admin/platforms')).toBe('Networks');
});
