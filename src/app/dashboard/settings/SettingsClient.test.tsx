import { useRouter } from 'next/navigation';

import { render, screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';

import { ToastProvider } from '@/components/ds';
import { apiBrowser } from '@/lib/api/browser';
import { ApiError } from '@/lib/api/errors';
import { authClient } from '@/lib/auth-client';

import SettingsClient, { type PrefsDto } from './SettingsClient';

const push = jest.fn();
const refresh = jest.fn();
const setActiveWorkspace = jest.fn();
const setUserWorkspaces = jest.fn();
let canEdit = true;
let isOwner = true;

jest.mock('../DashboardContext', () => ({
  useDashboard: () => ({
    can: () => canEdit,
    isOwner,
    user: { id: 'user-1', email: 'tom@acme.co' },
  }),
}));
jest.mock('@/contexts/WorkspaceContext', () => ({
  useWorkspace: () => ({
    activeWorkspace: { id: 'workspace-1', name: 'Acme', slug: 'acme' },
    userWorkspaces: [{ id: 'workspace-1', name: 'Acme', slug: 'acme' }],
    setActiveWorkspace,
    setUserWorkspaces,
  }),
}));
jest.mock('@/lib/api/browser', () => ({ apiBrowser: { get: jest.fn(), put: jest.fn(), patch: jest.fn(), delete: jest.fn() } }));
const api = apiBrowser as jest.Mocked<typeof apiBrowser>;
jest.mock('@/lib/auth-client', () => ({
  authClient: { changePassword: jest.fn() },
}));

const profile: PrefsDto = {
  displayName: 'Tom Merritt',
  timezone: 'UTC',
  dateFormat: 'MM/DD/YYYY',
  emailNotifications: true,
  postReminders: true,
  weeklyReports: false,
};

function view() {
  return render(
    <ToastProvider>
      <SettingsClient
        workspace={{ id: 'workspace-1', name: 'Acme', slug: 'acme' }}
        profile={profile}
      />
    </ToastProvider>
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
  api.put.mockReset().mockResolvedValue(undefined);
  api.patch.mockReset().mockResolvedValue({});
  api.delete.mockReset().mockResolvedValue(undefined);
  canEdit = true;
  isOwner = true;
  (useRouter as jest.Mock).mockReturnValue({ push, refresh });
});

it('saves workspace identity through the workspace API', async () => {
  api.patch.mockResolvedValue({ data: { id: 'workspace-1', name: 'Acme Studio', slug: 'acmestudio' } });
  view();

  await userEvent.clear(screen.getByLabelText('Name'));
  await userEvent.type(screen.getByLabelText('Name'), 'Acme Studio');
  await userEvent.clear(screen.getByLabelText(/^Slug/));
  await userEvent.type(screen.getByLabelText(/^Slug/), 'Acme Studio!');
  await userEvent.click(screen.getByRole('button', { name: 'Save changes' }));

  await waitFor(() =>
    expect(api.patch).toHaveBeenCalledWith('/api/v1/workspaces/workspace-1', { name: 'Acme Studio', slug: 'acmestudio' })
  );
  expect(setUserWorkspaces).toHaveBeenCalledWith([{ id: 'workspace-1', name: 'Acme Studio', slug: 'acmestudio' }]);
});

it('shows a taken slug under the slug field', async () => {
  api.patch.mockRejectedValue(new ApiError(422, 'The given data was invalid.', null, 'validation_error', null, { slug: ['The slug has already been taken.'] }));
  view();

  await userEvent.type(screen.getByLabelText(/^Slug/), '-two');
  await userEvent.click(screen.getByRole('button', { name: 'Save changes' }));

  expect(await screen.findByText('The slug has already been taken.')).toBeVisible();
});

it('saves profile/preferences and validates password changes', async () => {
  (authClient.changePassword as jest.Mock).mockResolvedValue({ error: null });
  view();

  await userEvent.clear(screen.getByLabelText('Display name'));
  await userEvent.type(screen.getByLabelText('Display name'), 'Tom M');
  await userEvent.click(screen.getByText('Weekly reports'));
  await userEvent.click(screen.getByRole('button', { name: 'Save preferences' }));
  await waitFor(() => expect(api.patch).toHaveBeenCalled());
  expect(api.put).toHaveBeenCalledWith('/user/profile-information', { name: 'Tom M', email: 'tom@acme.co' });
  expect(api.patch).toHaveBeenCalledWith('/api/v1/me/preferences', {
    timezone: 'UTC',
    date_format: 'MM/DD/YYYY',
    email_notifications: true,
    post_reminders: true,
    weekly_reports: true,
  });

  await userEvent.type(screen.getByLabelText(/Current password/), 'old-password');
  await userEvent.type(screen.getByLabelText(/New password/), 'StrongPass1!');
  await userEvent.click(screen.getByRole('button', { name: 'Update password' }));
  expect(authClient.changePassword).toHaveBeenCalledWith({
    currentPassword: 'old-password',
    newPassword: 'StrongPass1!',
    revokeOtherSessions: true,
  });
});

it('keeps failed deletion recoverable and hides workspace mutations without permission', async () => {
  api.delete.mockRejectedValue(new ApiError(409, 'You cannot delete your last workspace.', null, 'conflict_error', null, {}));
  const first = view();
  await userEvent.click(screen.getByRole('button', { name: 'Delete workspace' }));
  const dialog = screen.getByRole('dialog', { name: 'Delete Acme?' });
  await userEvent.type(within(dialog).getByLabelText('Type Acme to confirm'), 'Acme');
  await userEvent.click(within(dialog).getByRole('button', { name: 'Delete workspace' }));
  expect(await screen.findByText('Could not delete the workspace')).toBeVisible();
  expect(api.delete).toHaveBeenCalledWith('/api/v1/workspaces/workspace-1');
  expect(dialog).toHaveAttribute('open');

  first.unmount();
  canEdit = false;
  isOwner = false;
  view();
  expect(screen.queryByRole('button', { name: 'Save changes' })).not.toBeInTheDocument();
  expect(screen.queryByRole('button', { name: 'Delete workspace' })).not.toBeInTheDocument();
});

it('explains a wrong current password and any other password rule', async () => {
  (authClient.changePassword as jest.Mock)
    .mockResolvedValueOnce({ error: { status: 422, message: 'The provided password does not match your current password.', fieldErrors: { current_password: ['x'] } } })
    .mockResolvedValueOnce({ error: { status: 422, message: 'The password field must contain at least one symbol.', fieldErrors: { password: ['x'] } } });
  view();

  await userEvent.type(screen.getByLabelText(/Current password/), 'wrong-password');
  await userEvent.type(screen.getByLabelText(/New password/), 'StrongPass1!');
  await userEvent.click(screen.getByRole('button', { name: 'Update password' }));
  expect(await screen.findByText('Current password is wrong.')).toBeVisible();

  await userEvent.click(screen.getByRole('button', { name: 'Update password' }));
  expect(await screen.findByText('The password field must contain at least one symbol.')).toBeVisible();
});

describe('your data', () => {
  beforeEach(() => {
    push.mockReset();
    api.get.mockReset();
    URL.createObjectURL = jest.fn(() => 'blob:export');
    URL.revokeObjectURL = jest.fn();
    jest.spyOn(HTMLAnchorElement.prototype, 'click').mockImplementation(() => undefined);
  });

  it('downloads the account export as a JSON file', async () => {
    api.get.mockResolvedValue({ account: { email: 'tom@acme.co' } });
    view();

    await userEvent.click(screen.getByRole('button', { name: 'Export my data' }));

    expect(api.get).toHaveBeenCalledWith('/api/v1/me/export');
    const blob = (URL.createObjectURL as jest.Mock).mock.calls[0][0] as Blob;
    expect(blob.type).toBe('application/json');
    expect(HTMLAnchorElement.prototype.click).toHaveBeenCalled();
  });

  it('deletes the account after the password is confirmed', async () => {
    isOwner = false;
    view();

    await userEvent.click(screen.getByRole('button', { name: 'Delete account' }));
    const dialog = screen.getByRole('dialog', { name: 'Delete your account?' });
    const confirm = within(dialog).getByRole('button', { name: 'Delete account' });
    expect(confirm).toBeDisabled();
    await userEvent.type(within(dialog).getByLabelText('Password'), 'secret-password');
    await userEvent.click(confirm);

    expect(api.delete).toHaveBeenCalledWith('/api/v1/me', { password: 'secret-password' });
    await waitFor(() => expect(push).toHaveBeenCalledWith('/'));
  });

  it('warns that owned workspaces go with the account and shows why a deletion failed', async () => {
    api.delete.mockRejectedValueOnce(new ApiError(429, 'Too many requests.', 'RATE_LIMIT_EXCEEDED', 'rate_limit_error', null, {}));
    view();

    await userEvent.click(screen.getByRole('button', { name: 'Delete account' }));
    const dialog = screen.getByRole('dialog', { name: 'Delete your account?' });
    expect(dialog).toHaveTextContent('every workspace you own is deleted for all its members');
    await userEvent.type(within(dialog).getByLabelText('Password'), 'secret-password');
    await userEvent.click(within(dialog).getByRole('button', { name: 'Delete account' }));

    expect(await within(dialog).findByText('Too many requests.')).toBeVisible();
    expect(push).not.toHaveBeenCalled();
  });
});
