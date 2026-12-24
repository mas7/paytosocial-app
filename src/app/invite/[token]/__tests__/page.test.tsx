import { redirect } from 'next/navigation';

import { render, screen } from '@testing-library/react';

import InvitePage from '@/app/invite/[token]/page';
import { ApiError } from '@/lib/api/errors';
import { apiServer, getCurrentUser } from '@/lib/api/server';

jest.mock('@/components/InviteAcceptance', () => ({
  __esModule: true,
  default: (props: unknown) => <output data-testid="invite-props">{JSON.stringify(props)}</output>,
}));

jest.mock('@/lib/api/server', () => ({
  apiServer: jest.fn(),
  getCurrentUser: jest.fn(),
}));

const preview = {
  email: 'tom@example.com',
  role: 'member',
  status: 'pending',
  expires_at: '2999-09-10T00:00:00+00:00',
  workspace_name: 'Acme Studio',
  inviter_name: 'Maya Khan',
  member_count: 4,
  connected_platforms: ['linkedin', 'twitter'],
};

beforeEach(() => {
  (getCurrentUser as jest.Mock).mockResolvedValue({ id: 'tom-id', email: 'tom@example.com' });
  (apiServer as jest.Mock).mockResolvedValue({ data: preview });
});

async function renderPage() {
  render(await InvitePage({ params: Promise.resolve({ token: 'token-123' }) }));
  return screen.getByTestId('invite-props').textContent ?? '';
}

it('builds the pending invitation view model from the preview API', async () => {
  const props = await renderPage();

  expect(apiServer).toHaveBeenCalledWith('/api/v1/invitations/token-123');
  expect(props).toContain('"inviterName":"Maya Khan"');
  expect(props).toContain('"workspaceName":"Acme Studio"');
  expect(props).toContain('"memberCount":4');
  expect(props).toContain('"connectedPlatforms":["li","x"]');
  expect(props).toContain('"isExpired":false');
});

it.each(['accepted', 'cancelled', 'expired'] as const)('preserves the %s state', async (status) => {
  (apiServer as jest.Mock).mockResolvedValue({ data: { ...preview, status } });

  expect(await renderPage()).toContain(`"status":"${status}"`);
});

it('renders an invalid invitation state when the token is unknown', async () => {
  (apiServer as jest.Mock).mockRejectedValue(new ApiError(404, 'Not found.', 'NOT_FOUND', 'not_found_error', null, {}));

  expect(await renderPage()).toContain('"invitation":null');
  expect(redirect).not.toHaveBeenCalled();
});

it('passes the signed-in email so mismatches remain visible', async () => {
  (getCurrentUser as jest.Mock).mockResolvedValue({ id: 'other-id', email: 'other@example.com' });

  expect(await renderPage()).toContain('"userEmail":"other@example.com"');
});

it('uses callbackUrl when authentication is required', async () => {
  (getCurrentUser as jest.Mock).mockResolvedValue(null);
  (redirect as unknown as jest.Mock).mockImplementation((url: string) => {
    throw new Error(url);
  });

  await expect(InvitePage({ params: Promise.resolve({ token: 'token-123' }) })).rejects.toThrow(
    '/auth/sign-in?callbackUrl=/invite/token-123'
  );
  expect(apiServer).not.toHaveBeenCalled();
});
