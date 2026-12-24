import { usePathname, useRouter } from 'next/navigation';

import { render, screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';

import type { DashboardSession } from '@/app/dashboard/DashboardContext';
import DashboardShell from '@/app/dashboard/DashboardShell';
import ImpersonationBanner from '@/app/dashboard/ImpersonationBanner';
import { ToastProvider } from '@/components/ds';
import { WorkspaceProvider } from '@/contexts/WorkspaceContext';
import { apiBrowser, onSessionEnded } from '@/lib/api/browser';
import { ApiError } from '@/lib/api/errors';

jest.mock('next/dynamic', () => () => () => null);
jest.mock(
  '@/components/dashboard/SpotlightSearch',
  () =>
    function MockSpotlightSearch() {
      return <button>Search</button>;
    }
);
jest.mock('@/lib/api/browser', () => ({
  apiBrowser: { post: jest.fn().mockResolvedValue({}), delete: jest.fn() },
  onSessionEnded: jest.fn(),
}));
const remove = apiBrowser.delete as jest.Mock;
const sessionEnded = onSessionEnded as jest.Mock;

const admin = { id: 'admin-1', name: 'Ada Admin', email: 'admin@paytosocial.test' };
const customer = { id: 'user-1', name: 'Cleo Customer', email: 'cleo@acme.co', image: null };

const session = (impersonator: DashboardSession['impersonator']): DashboardSession => ({
  user: customer,
  workspace: null,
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
  platformPermissions: [],
  impersonator,
});

function renderShell(impersonator: DashboardSession['impersonator']) {
  return render(
    <WorkspaceProvider initialWorkspaces={[]} initialActiveWorkspace={null}>
      <DashboardShell session={session(impersonator)}>
        <p>Page content</p>
      </DashboardShell>
    </WorkspaceProvider>
  );
}

function renderBanner(navigate: (url: string) => void) {
  return render(
    <ToastProvider>
      <ImpersonationBanner user={customer} impersonator={admin} navigate={navigate} />
    </ToastProvider>
  );
}

beforeEach(() => {
  remove.mockReset();
  (useRouter as jest.Mock).mockReturnValue({ push: jest.fn(), refresh: jest.fn() });
  (usePathname as jest.Mock).mockReturnValue('/dashboard');
});

it('shows on every dashboard page who is signed in and on whose behalf', () => {
  renderShell(admin);

  const banner = screen.getByRole('region', { name: 'Impersonation' });
  expect(banner).toHaveTextContent(
    'You are signed in as Cleo Customer (cleo@acme.co) on behalf of admin@paytosocial.test'
  );
  expect(screen.getByRole('button', { name: 'Stop impersonating' })).toBeVisible();
  expect(screen.getByText('Page content')).toBeVisible();
});

it('renders nothing outside impersonation', () => {
  renderShell(null);

  expect(screen.queryByRole('region', { name: 'Impersonation' })).not.toBeInTheDocument();
  expect(screen.queryByRole('button', { name: 'Stop impersonating' })).not.toBeInTheDocument();
});

it('stops impersonating and reloads the platform users page as the admin', async () => {
  remove.mockResolvedValue(undefined);
  const navigate = jest.fn();
  renderBanner(navigate);

  await userEvent.click(screen.getByRole('button', { name: 'Stop impersonating' }));

  expect(remove).toHaveBeenCalledWith('/api/v1/admin/impersonation');
  await waitFor(() => expect(navigate).toHaveBeenCalledWith('/dashboard/admin/users'));
});

it('keeps the page and explains when stopping fails', async () => {
  remove.mockRejectedValue(
    new ApiError(500, 'Server error', 'INTERNAL_ERROR', 'server_error', null, {})
  );
  const navigate = jest.fn();
  renderBanner(navigate);

  await userEvent.click(screen.getByRole('button', { name: 'Stop impersonating' }));

  expect(await screen.findByText("Couldn't stop impersonating")).toBeVisible();
  expect(navigate).not.toHaveBeenCalled();
});

it('sends the admin to sign-in when stopping finds the session already ended', async () => {
  remove.mockRejectedValue(new ApiError(401, 'Unauthenticated.', 'UNAUTHENTICATED', 'authentication_error', null, {}));
  const navigate = jest.fn();
  renderBanner(navigate);

  await userEvent.click(screen.getByRole('button', { name: 'Stop impersonating' }));

  expect(await screen.findByText('Your session has ended')).toBeVisible();
  expect(navigate).toHaveBeenCalledWith('/auth/sign-in?callbackUrl=/dashboard');
  expect(screen.queryByText("Couldn't stop impersonating")).not.toBeInTheDocument();
  expect(screen.getByRole('button', { name: 'Stop impersonating' })).toBeDisabled();
});

it('makes the dashboard send any ended session to sign-in, and stops listening when it unmounts', () => {
  const stopListening = jest.fn();
  sessionEnded.mockReturnValue(stopListening);

  const { unmount } = renderShell(admin);

  expect(sessionEnded).toHaveBeenCalledWith(expect.any(Function));
  unmount();
  expect(stopListening).toHaveBeenCalled();
});
