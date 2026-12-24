/** @jest-environment node */

import { apiServer } from '@/lib/api/server';
import { getDashboardContext } from '@/lib/dashboard-context';

import PlatformUsersPage from './page';

jest.mock('@/lib/api/server', () => ({ apiServer: jest.fn() }));
jest.mock('@/lib/dashboard-context', () => ({ getDashboardContext: jest.fn() }));
jest.mock('next/navigation', () => ({
  redirect: (path: string) => {
    throw new Error(`redirect:${path}`);
  },
}));

const context = getDashboardContext as jest.Mock;
const server = apiServer as jest.Mock;

beforeEach(() => jest.clearAllMocks());

it('redirects anyone without the user-directory permission before reading it', async () => {
  context.mockResolvedValue({ platformPermissions: ['platform.operations.view'] });

  await expect(PlatformUsersPage()).rejects.toThrow('redirect:/dashboard');
  expect(server).not.toHaveBeenCalled();
});

it('reads the newest 100 users from the admin API', async () => {
  context.mockResolvedValue({ user: { id: 'admin-1' }, platformPermissions: ['platform.users.view'] });
  const row = { name: 'Ann', email: 'ann@example.com', image: null, email_verified: true, trial_ends_at: null, created_at: '2026-10-01T00:00:00+00:00' };
  server.mockResolvedValue({ data: Array.from({ length: 100 }, (_, i) => ({ ...row, id: `u${i}` })), meta: { total: 140 } });

  const page = await PlatformUsersPage();

  expect(server).toHaveBeenCalledWith('/api/v1/admin/users?per_page=100');
  expect(JSON.stringify(page)).toContain('latest 100 of 140 users');
});
