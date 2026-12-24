import { cache } from 'react';

import { cookies } from 'next/headers';
import { redirect } from 'next/navigation';

import type { CurrentUser, Impersonator, Subscription, Workspace } from '@/lib/api/contracts';
import { fetchSubscription, fetchWorkspaces } from '@/lib/api/queries';
import { getCurrentUser } from '@/lib/api/server';
import { can, type WorkspaceAction, type WorkspaceRole } from '@/lib/permissions';

export interface DashboardContext {
  user: CurrentUser;
  workspaces: Workspace[];
  /** Active workspace (cookie `activeWorkspaceId` when the user belongs to it, else the newest). Null when the user has none. */
  workspace: Workspace | null;
  role: WorkspaceRole;
  can: (action: WorkspaceAction) => boolean;
  /** The signed-in user's own free trial. */
  trial: DashboardTrial;
  /** True when the user has a paid subscription (trial messaging is hidden). */
  subscribed: boolean;
  /** Internal staff permissions, for showing admin tools. */
  platformPermissions: string[];
  /** The platform admin signed in as this user, or null outside impersonation. */
  impersonator: Impersonator | null;
}

export interface DashboardTrial {
  /** ISO timestamp. */
  endsAt: string;
  daysLeft: number;
  active: boolean;
}

const DAY = 24 * 60 * 60 * 1000;

/** Staff pages in sidebar order, with the permission each needs. */
const STAFF_PAGES = [
  { permission: 'platform.users.view', href: '/dashboard/admin/users' },
  { permission: 'platform.operations.view', href: '/dashboard/admin/operations' },
  { permission: 'platform.settings.manage', href: '/dashboard/admin/platforms' },
];

/**
 * Where a user without a workspace goes. Staff never need a workspace (or a subscription): they land on their
 * first staff page. Customers are asked to create a workspace.
 */
export function workspaceRequiredPath(platformPermissions: string[]): string {
  return STAFF_PAGES.find((page) => platformPermissions.includes(page.permission))?.href ?? '/dashboard/workspaces/new';
}

/**
 * Per-request dashboard session for server components, read from the Laravel
 * API: who is signed in, their workspaces with their role in each, the active
 * one, and their trial. Cached per request, so layout and page share one lookup.
 */
export const getDashboardContext = cache(async (): Promise<DashboardContext> => {
  const user = await getCurrentUser();
  if (!user) redirect('/auth/sign-in?callbackUrl=/dashboard');

  const [workspaces, subscription, cookieStore] = await Promise.all([fetchWorkspaces(), fetchSubscription(), cookies()]);

  // The cookie is only a preference; the API decides which workspaces the user belongs to.
  const cookieId = cookieStore.get('activeWorkspaceId')?.value;
  const workspace = workspaces.find((w) => w.id === cookieId) ?? workspaces[workspaces.length - 1] ?? null;
  const role: WorkspaceRole = workspace?.role ?? 'viewer';

  return {
    user,
    workspaces,
    workspace,
    role,
    can: (action) => can(role, action),
    trial: toDashboardTrial(subscription),
    subscribed: isSubscribed(subscription),
    platformPermissions: user.platform_permissions ?? [],
    impersonator: user.impersonator ?? null,
  };
});

function isSubscribed(subscription: Subscription): boolean {
  if (subscription.on_trial) return false;

  return ['active', 'past_due'].includes(subscription.status) || subscription.on_grace_period;
}

function toDashboardTrial(subscription: Subscription): DashboardTrial {
  const endsAt = subscription.trial_ends_at ?? new Date().toISOString();
  const daysLeft = Math.max(0, Math.ceil((Date.parse(endsAt) - Date.now()) / DAY));

  return { endsAt, daysLeft, active: subscription.on_trial && daysLeft > 0 };
}
