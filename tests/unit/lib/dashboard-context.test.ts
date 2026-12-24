/**
 * @jest-environment node
 */
import { cookies } from 'next/headers';
import { redirect } from 'next/navigation';

import { apiServer, getCurrentUser } from '@/lib/api/server';
import { getDashboardContext, workspaceRequiredPath } from '@/lib/dashboard-context';

jest.mock('next/headers', () => ({ cookies: jest.fn() }));
jest.mock('@/lib/api/server', () => ({ apiServer: jest.fn(), getCurrentUser: jest.fn() }));
jest.mock('react', () => ({ ...jest.requireActual('react'), cache: (fn: unknown) => fn }));

const user = { id: 'u1', email: 'ada@example.com', name: 'Ada', image: null, emailVerified: true, platform_permissions: ['platform.operations.view'] };
const workspaces = [
  { id: 'w1', name: 'First', slug: 'first', settings: {}, role: 'owner', created_at: '2026-01-01T00:00:00Z', updated_at: '2026-01-01T00:00:00Z' },
  { id: 'w2', name: 'Client', slug: 'client', settings: {}, role: 'member', created_at: '2026-02-01T00:00:00Z', updated_at: '2026-02-01T00:00:00Z' },
];

function respond(subscription: Record<string, unknown>) {
  (apiServer as jest.Mock).mockImplementation(async (path: string) => {
    if (path === '/api/v1/workspaces') return { data: workspaces };
    if (path === '/api/v1/billing/subscription') return { data: subscription };
    throw new Error(`unexpected ${path}`);
  });
}

function activeCookie(value?: string) {
  (cookies as jest.Mock).mockResolvedValue({ get: (name: string) => (name === 'activeWorkspaceId' && value ? { value } : undefined) });
}

beforeEach(() => {
  jest.useFakeTimers().setSystemTime(new Date('2026-10-10T12:00:00Z'));
  (getCurrentUser as jest.Mock).mockResolvedValue(user);
  (redirect as unknown as jest.Mock).mockImplementation(() => {
    throw new Error('NEXT_REDIRECT');
  });
  respond({ status: 'trialing', on_trial: true, trial_ends_at: '2026-10-13T12:00:00Z' });
  activeCookie();
});

afterEach(() => jest.useRealTimers());

it('sends signed-out visitors to sign-in', async () => {
  (getCurrentUser as jest.Mock).mockResolvedValue(null);

  await expect(getDashboardContext()).rejects.toThrow('NEXT_REDIRECT');
  expect(redirect).toHaveBeenCalledWith('/auth/sign-in?callbackUrl=/dashboard');
});

it('uses the workspace from the cookie, with the role the API reports', async () => {
  activeCookie('w2');

  const ctx = await getDashboardContext();

  expect(ctx.workspace?.id).toBe('w2');
  expect(ctx.role).toBe('member');
  expect(ctx.can('invite_member')).toBe(false);
  expect(ctx.workspaces).toHaveLength(2);
  expect(ctx.platformPermissions).toEqual(['platform.operations.view']);
});

it('ignores a cookie naming a workspace the user does not belong to', async () => {
  activeCookie('someone-elses-workspace');

  const ctx = await getDashboardContext();

  expect(ctx.workspace?.id).toBe('w2');
});

it('reports the trial from the subscription endpoint', async () => {
  const ctx = await getDashboardContext();

  expect(ctx.trial).toEqual({ endsAt: '2026-10-13T12:00:00Z', daysLeft: 3, active: true });
  expect(ctx.subscribed).toBe(false);
});

it('marks paying subscribers so the trial messaging can hide', async () => {
  respond({ status: 'active', on_trial: false, trial_ends_at: null });

  const ctx = await getDashboardContext();

  expect(ctx.subscribed).toBe(true);
  expect(ctx.trial.active).toBe(false);
});

it('exposes the admin behind an impersonated session', async () => {
  const impersonator = { id: 'admin-1', name: 'Ann Admin', email: 'admin@paytosocial.test' };
  (getCurrentUser as jest.Mock).mockResolvedValue({ ...user, platform_permissions: [], impersonator });

  const ctx = await getDashboardContext();

  expect(ctx.impersonator).toEqual(impersonator);
});

it('has no impersonator in a normal session, or when /me omits the field', async () => {
  (getCurrentUser as jest.Mock).mockResolvedValue({ ...user, impersonator: null });
  expect((await getDashboardContext()).impersonator).toBeNull();

  (getCurrentUser as jest.Mock).mockResolvedValue(user);
  expect((await getDashboardContext()).impersonator).toBeNull();
});

describe('workspaceRequiredPath', () => {
  it('asks a customer without a workspace to create one', () => {
    expect(workspaceRequiredPath([])).toBe('/dashboard/workspaces/new');
  });

  it('sends staff, who never need a workspace, to their first staff page', () => {
    expect(workspaceRequiredPath(['platform.operations.view', 'platform.users.view'])).toBe('/dashboard/admin/users');
    expect(workspaceRequiredPath(['platform.operations.view'])).toBe('/dashboard/admin/operations');
    expect(workspaceRequiredPath(['platform.settings.manage'])).toBe('/dashboard/admin/platforms');
  });

  it('treats staff with no page of their own (billing view) like customers', () => {
    expect(workspaceRequiredPath(['platform.billing.view'])).toBe('/dashboard/workspaces/new');
  });
});
