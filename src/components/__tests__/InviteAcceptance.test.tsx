import { useRouter } from 'next/navigation';

import { render, screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';

import InviteAcceptance, { type InvitationView } from '@/components/InviteAcceptance';
import { apiBrowser } from '@/lib/api/browser';
import { ApiError } from '@/lib/api/errors';

jest.mock('@/lib/api/browser', () => ({ apiBrowser: { post: jest.fn() } }));

const push = jest.fn();
const fetchMock = apiBrowser.post as jest.Mock;
const pendingInvite: InvitationView = {
  email: 'tom@example.com',
  role: 'member',
  workspaceName: 'Acme Studio',
  inviterName: 'Maya Khan',
  memberCount: 4,
  connectedPlatforms: ['x', 'li'],
  status: 'pending',
  expiresAt: '2026-09-10T00:00:00.000Z',
  expiresInDays: 6,
  isExpired: false,
};

beforeEach(() => {
  fetchMock.mockReset();
  (useRouter as jest.Mock).mockReturnValue({ push });
});

it('waits for explicit acceptance', () => {
  render(<InviteAcceptance token="token" invitation={pendingInvite} userEmail="tom@example.com" />);

  expect(fetchMock).not.toHaveBeenCalled();
});

it('accepts once, switches to the joined workspace and redirects', async () => {
  fetchMock.mockResolvedValue({ data: { id: 'workspace-9', name: 'Acme Studio' } });
  render(<InviteAcceptance token="token" invitation={pendingInvite} />);

  await userEvent.click(screen.getByRole('button', { name: 'Accept invitation' }));

  expect(fetchMock).toHaveBeenCalledTimes(1);
  expect(fetchMock).toHaveBeenCalledWith('/api/v1/invitations/accept', { token: 'token' });
  await waitFor(() => expect(push).toHaveBeenCalledWith('/dashboard?success=workspace-joined'));
  expect(document.cookie).toContain('activeWorkspaceId=workspace-9');
});

it('asks for the invited account instead of offering to accept with another email', () => {
  render(<InviteAcceptance token="token" invitation={pendingInvite} userEmail="other@example.com" />);

  expect(screen.getByText(/Sign in as/)).toHaveTextContent('Sign in as tom@example.com to accept it.');
  expect(screen.getByRole('button', { name: 'Accept invitation' })).toBeDisabled();
});

it('declines locally without mutating the invitation', async () => {
  render(<InviteAcceptance token="token" invitation={pendingInvite} />);

  await userEvent.click(screen.getByRole('button', { name: 'Decline' }));

  expect(fetchMock).not.toHaveBeenCalled();
  expect(push).toHaveBeenCalledWith('/dashboard');
});

it('restores the accept action after a failed request', async () => {
  fetchMock.mockRejectedValue(new ApiError(409, 'Invitation could not be accepted', null, 'conflict_error', null, {}));
  render(<InviteAcceptance token="token" invitation={pendingInvite} />);

  await userEvent.click(screen.getByRole('button', { name: 'Accept invitation' }));

  expect(await screen.findByRole('alert')).toHaveTextContent('Invitation could not be accepted');
  await waitFor(() =>
    expect(screen.getByRole('button', { name: 'Accept invitation' })).toBeEnabled()
  );
});
