import { render, screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';

import { ToastProvider } from '@/components/ds';
import { apiBrowser } from '@/lib/api/browser';
import { ApiError } from '@/lib/api/errors';

import UsersTable, { type PlatformUser } from './UsersTable';

jest.mock('@/lib/api/browser', () => ({ apiBrowser: { post: jest.fn() } }));
const post = apiBrowser.post as jest.Mock;

const users: PlatformUser[] = [
  {
    id: 'admin-1',
    name: 'Admin User',
    email: 'admin@paytosocial.local',
    emailVerified: true,
    trialEndsAt: null,
    createdAt: '2026-09-01T10:00:00.000Z',
  },
  {
    id: 'user-2',
    name: 'Early User',
    email: 'early@acme.test',
    emailVerified: false,
    trialEndsAt: '2026-01-31T10:00:00.000Z',
    createdAt: '2026-01-01T10:00:00.000Z',
  },
];

function view(props: { canImpersonate?: boolean; navigate?: (url: string) => void } = {}) {
  return render(
    <ToastProvider>
      <UsersTable
        users={users}
        viewerId="admin-1"
        canImpersonate={props.canImpersonate ?? false}
        navigate={props.navigate}
      />
    </ToastProvider>
  );
}

function rowOf(email: string): HTMLElement {
  const row = screen.getByText(email).closest('[role="row"]');
  if (!(row instanceof HTMLElement)) throw new Error(`no row for ${email}`);
  return row;
}

beforeEach(() => post.mockReset());

it('shows the real signup details and trial state an admin needs', () => {
  const in22Days = new Date(Date.now() + 22 * 24 * 60 * 60 * 1000 - 60_000).toISOString();
  render(
    <ToastProvider>
      <UsersTable
        viewerId="someone-else"
        canImpersonate={false}
        users={[
          {
            id: 'user-1',
            name: 'Admin User',
            email: 'admin@paytosocial.local',
            emailVerified: true,
            trialEndsAt: in22Days,
            createdAt: '2026-09-01T10:00:00.000Z',
          },
          {
            id: 'user-2',
            name: 'Early User',
            email: 'early@acme.test',
            emailVerified: false,
            trialEndsAt: '2026-01-31T10:00:00.000Z',
            createdAt: '2026-01-01T10:00:00.000Z',
          },
          {
            id: 'user-3',
            name: 'Staff User',
            email: 'staff@paytosocial.local',
            emailVerified: true,
            trialEndsAt: null,
            createdAt: '2026-01-01T10:00:00.000Z',
          },
        ]}
      />
    </ToastProvider>
  );

  expect(screen.getByText('Admin User')).toBeVisible();
  expect(screen.getByText('admin@paytosocial.local')).toBeVisible();
  expect(screen.getAllByText('Verified')).toHaveLength(2);
  expect(screen.getByText('22 days left')).toBeVisible();
  expect(screen.getByText('Trial ended')).toBeVisible();
  expect(screen.getByText('No trial')).toBeVisible();
  expect(screen.queryByText(/free posts?|\d+ \/ \d+/i)).not.toBeInTheDocument();
});

it('offers no impersonation without the permission', () => {
  view({ canImpersonate: false });

  expect(screen.queryByRole('button', { name: /Impersonate/ })).not.toBeInTheDocument();
});

it('offers impersonation on other users rows, never on the viewer own row', () => {
  view({ canImpersonate: true });

  expect(
    within(rowOf('early@acme.test')).getByRole('button', { name: 'Impersonate early@acme.test' })
  ).toBeVisible();
  expect(
    within(rowOf('admin@paytosocial.local')).queryByRole('button', { name: /Impersonate/ })
  ).not.toBeInTheDocument();
});

it('signs in as the user and reloads the dashboard', async () => {
  post.mockResolvedValue({ data: { impersonating: { id: 'user-2' } } });
  const navigate = jest.fn();
  view({ canImpersonate: true, navigate });

  await userEvent.click(screen.getByRole('button', { name: 'Impersonate early@acme.test' }));

  expect(post).toHaveBeenCalledWith('/api/v1/admin/users/user-2/impersonate');
  await waitFor(() => expect(navigate).toHaveBeenCalledWith('/dashboard'));
});

it('explains a refusal and stays on the page', async () => {
  post.mockRejectedValue(
    new ApiError(403, 'This action is forbidden.', 'FORBIDDEN', 'authorization_error', null, {})
  );
  const navigate = jest.fn();
  view({ canImpersonate: true, navigate });

  await userEvent.click(screen.getByRole('button', { name: 'Impersonate early@acme.test' }));

  expect(await screen.findByText("Couldn't impersonate early@acme.test")).toBeVisible();
  expect(navigate).not.toHaveBeenCalled();
});
