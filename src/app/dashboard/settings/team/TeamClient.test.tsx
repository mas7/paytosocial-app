import { useRouter } from 'next/navigation';

import { render, screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';

import { ToastProvider } from '@/components/ds';
import { apiBrowser } from '@/lib/api/browser';
import { ApiError } from '@/lib/api/errors';

import TeamClient, { type InviteDto, type MemberDto } from './TeamClient';

const refresh = jest.fn();
let dashboard = {
  user: { id: 'owner-user' },
  isOwner: true,
  canInvite: true,
};

jest.mock('@/lib/api/browser', () => ({ apiBrowser: { post: jest.fn(), patch: jest.fn(), delete: jest.fn() } }));
const api = apiBrowser as jest.Mocked<typeof apiBrowser>;

jest.mock('../../DashboardContext', () => ({
  useDashboard: () => dashboard,
}));

const members: MemberDto[] = [
  {
    id: 'owner-member',
    userId: 'owner-user',
    name: 'Tom Merritt',
    email: 'tom@acme.co',
    role: 'owner',
  },
  {
    id: 'member-1',
    userId: 'member-user',
    name: 'Maya Chen',
    email: 'maya@acme.co',
    role: 'member',
  },
];
const invites: InviteDto[] = [
  {
    id: 'invite-1',
    email: 'pending@acme.co',
    role: 'viewer',
    expiresAt: '2099-09-30T08:00:00.000Z',
  },
];

function view() {
  return render(
    <ToastProvider>
      <TeamClient members={members} invites={invites} workspaceId="workspace-1" />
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
  api.post.mockReset().mockResolvedValue({});
  api.patch.mockReset().mockResolvedValue(undefined);
  api.delete.mockReset().mockResolvedValue(undefined);
  dashboard = { user: { id: 'owner-user' }, isOwner: true, canInvite: true };
  (useRouter as jest.Mock).mockReturnValue({ refresh });
});

it('validates and sends invitations through the workspace API', async () => {
  view();

  const send = screen.getByRole('button', { name: 'Send invitation' });
  expect(send).toBeDisabled();
  await userEvent.type(screen.getByLabelText('Email'), 'pending@acme.co');
  expect(screen.getByText('Already on the team or invited.')).toBeVisible();
  expect(send).toBeDisabled();

  await userEvent.clear(screen.getByLabelText('Email'));
  await userEvent.type(screen.getByLabelText('Email'), 'new@acme.co');
  await userEvent.click(send);
  await waitFor(() =>
    expect(api.post).toHaveBeenCalledWith('/api/v1/workspaces/workspace-1/invitations', { email: 'new@acme.co', role: 'member' })
  );
  expect(screen.getByText('Invitation sent')).toBeVisible();
  expect(refresh).toHaveBeenCalled();
});

it('supports role changes, resend, cancel, and recoverable member removal', async () => {
  view();

  await userEvent.click(screen.getByRole('button', { name: 'Member' }));
  await userEvent.click(screen.getByRole('menuitem', { name: 'Viewer' }));
  expect(api.patch).toHaveBeenCalledWith('/api/v1/workspaces/workspace-1/members/member-1', { role: 'viewer' });

  await userEvent.click(screen.getByRole('button', { name: 'Resend' }));
  expect(api.post).toHaveBeenCalledWith('/api/v1/workspaces/workspace-1/invitations/invite-1/reissue');
  expect(await screen.findByText('Invitation resent')).toBeVisible();
  await userEvent.click(screen.getByRole('button', { name: 'Cancel' }));
  expect(api.post).toHaveBeenCalledWith('/api/v1/workspaces/workspace-1/invitations/invite-1/cancel');

  await userEvent.click(screen.getByRole('button', { name: 'Member' }));
  await userEvent.click(screen.getByRole('menuitem', { name: 'Remove from workspace' }));
  const dialog = screen.getByRole('dialog', { name: 'Remove Maya Chen?' });
  api.delete.mockRejectedValueOnce(new ApiError(409, 'The last owner cannot be removed.', 'LAST_OWNER', 'conflict_error', null, {}));
  await userEvent.click(within(dialog).getByRole('button', { name: 'Remove' }));
  expect(await screen.findByText('Could not remove the member')).toBeVisible();
  expect(screen.getByText('The last owner cannot be removed.')).toBeVisible();
  expect(api.delete).toHaveBeenCalledWith('/api/v1/workspaces/workspace-1/members/member-1');
  expect(dialog).toHaveAttribute('open');
});

it('renders team and pending invitations read-only without invite permission', () => {
  dashboard = { user: { id: 'member-user' }, isOwner: false, canInvite: false };
  view();

  expect(screen.getByText('pending@acme.co')).toBeVisible();
  expect(screen.queryByText('Invite someone')).not.toBeInTheDocument();
  expect(screen.queryByRole('button', { name: 'Resend' })).not.toBeInTheDocument();
  expect(screen.queryByRole('button', { name: 'Member' })).not.toBeInTheDocument();
});
