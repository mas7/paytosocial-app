'use client';

import { createContext, useContext, useMemo, type ReactNode } from 'react';

import type { PlatformKey } from '@/components/sections/hero-plan/platforms';
import type { Impersonator, Workspace } from '@/lib/api/contracts';
import type { DashboardTrial } from '@/lib/dashboard-context';
import { can, type WorkspaceAction, type WorkspaceRole } from '@/lib/permissions';

export type AccountHealth = 'ok' | 'warn' | 'down';

/** Light account summary the shell needs for nav dots, banners and search. */
export interface ShellAccount {
  id: string;
  platform: PlatformKey;
  handle: string;
  health: AccountHealth;
  /** Scheduled posts that publish through this account. */
  scheduled: number;
  /** The channel or its login must be reconnected; its health is not about token expiry. */
  needsReconnect: boolean;
}

/** Scheduled posts going to channels that must be reconnected, or that PayToSocial lost access to. */
export interface UnhealthyScheduledPosts {
  needsReconnect: number;
  lostAccess: number;
}

export interface ShellNotification {
  id: string;
  text: string;
  when: string;
  tone: 'danger' | 'warning' | 'success';
  href: string;
}

/** The owner's plan that covers the active workspace, and whether it can publish now. */
export interface ShellPlan {
  canPublish: boolean;
  blockedReason: 'subscription_required' | 'email_verification_required' | null;
  ownerName: string | null;
  ownerEmail: string | null;
}

/** Slim rows behind the ⌘K palette, which searches posts, templates and accounts. */
export interface ShellPost {
  id: string;
  title: string;
  platform: PlatformKey;
  status: string;
  when: string;
}

export interface ShellTemplate {
  id: string;
  name: string;
  category: string;
}

/** Everything the layout resolves once per request and hands to the client shell. */
export interface DashboardSession {
  user: { id: string; name: string; email: string; image: string | null };
  workspace: Workspace | null;
  workspaces: Workspace[];
  role: WorkspaceRole;
  trial: DashboardTrial;
  /** The user has a paid plan, so trial messaging is hidden. */
  subscribed: boolean;
  /** Null when there is no active workspace. */
  plan: ShellPlan | null;
  /** Owner's email when the caller is not the owner (member billing notice). */
  billedTo: string | null;
  accounts: ShellAccount[];
  unhealthyScheduledPosts: UnhealthyScheduledPosts;
  postsCount: number;
  /** Most recent posts, for the palette only. */
  posts: ShellPost[];
  templates: ShellTemplate[];
  notifications: ShellNotification[];
  /** Internal staff permissions (platform.users.view, platform.operations.view/run), separate from the workspace role. */
  platformPermissions?: string[];
  /** The platform admin signed in as this user; the shell shows a banner while it is set. */
  impersonator?: Impersonator | null;
}

export interface DashboardValue extends DashboardSession {
  isOwner: boolean;
  isAdmin: boolean;
  isMember: boolean;
  isViewer: boolean;
  /** Anyone but a viewer. */
  canPost: boolean;
  canInvite: boolean;
  /** Owner only: cards and the spend cap. */
  canManageBilling: boolean;
  /** Owner and admin see Billing and Integrations in the nav. */
  canSeeBilling: boolean;
  /** Staff: the platform user directory. */
  canSeeUsers: boolean;
  /** Staff: the Operations page, and running its tools. */
  canSeeOperations: boolean;
  canRunOperations: boolean;
  /** Staff: switching social networks on or off for every workspace. */
  canManagePlatforms: boolean;
  /** Staff without a workspace: the dashboard is only their staff pages (staff need no workspace or plan). */
  staffConsole: boolean;
  can: (action: WorkspaceAction) => boolean;
  openAssistant: (prompt?: string) => void;
  openSearch: () => void;
}

const Ctx = createContext<DashboardValue | null>(null);

/** Fired on `window`; the assistant launcher and spotlight listen for these. */
export const ASSISTANT_EVENT = 'pts:assistant';
export const SEARCH_EVENT = 'pts:search';

export function DashboardProvider({ session, children }: { session: DashboardSession; children: ReactNode }) {
  const value = useMemo<DashboardValue>(() => {
    const { role } = session;
    const staff = session.platformPermissions ?? [];
    return {
      ...session,
      isOwner: role === 'owner',
      isAdmin: role === 'admin',
      isMember: role === 'member',
      isViewer: role === 'viewer',
      canPost: role !== 'viewer',
      canInvite: can(role, 'invite_member'),
      canManageBilling: can(role, 'manage_billing'),
      canSeeBilling: role === 'owner' || role === 'admin',
      canSeeUsers: staff.includes('platform.users.view'),
      canSeeOperations: staff.includes('platform.operations.view'),
      canRunOperations: staff.includes('platform.operations.run'),
      canManagePlatforms: staff.includes('platform.settings.manage'),
      staffConsole:
        !session.workspace &&
        ['platform.users.view', 'platform.operations.view', 'platform.settings.manage'].some((p) => staff.includes(p)),
      can: (action) => can(role, action),
      openAssistant: (prompt) => window.dispatchEvent(new CustomEvent(ASSISTANT_EVENT, { detail: { prompt } })),
      openSearch: () => window.dispatchEvent(new Event(SEARCH_EVENT)),
    };
  }, [session]);
  return <Ctx.Provider value={value}>{children}</Ctx.Provider>;
}

/** Role flags, workspace, free-post counter and shell actions for any client component under /dashboard. */
export function useDashboard(): DashboardValue {
  const v = useContext(Ctx);
  if (!v) throw new Error('useDashboard must be used inside the dashboard layout');
  return v;
}
