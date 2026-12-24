import type { ApiChannel, ApiNotification, ApiPost, ApiTemplateSummary, ApiUnhealthyScheduledPosts } from '@/lib/api/contracts';
import { accountHandle, platformKey, platformName } from '@/lib/platform-key';

import type { AccountHealth, ShellAccount, ShellNotification, ShellPost, ShellTemplate, UnhealthyScheduledPosts } from './DashboardContext';

/** The API-backed parts of the dashboard session; the layout adds the user, workspace and role. */
export interface ShellSessionData {
  accounts: ShellAccount[];
  unhealthyScheduledPosts: UnhealthyScheduledPosts;
  postsCount: number;
  posts: ShellPost[];
  templates: ShellTemplate[];
  notifications: ShellNotification[];
  billedTo: string | null;
}

const HEALTH: Record<ApiChannel['health_status'], AccountHealth> = {
  healthy: 'ok',
  needs_attention: 'warn',
  disconnected: 'down',
};

/** Channels with their health dot and how many scheduled posts publish through each (counted by the API). */
export function toHomeAccounts(channels: ApiChannel[]): ShellAccount[] {
  return channels.map((c) => {
    const key = platformKey(c.platform);
    return {
      id: c.id,
      platform: key,
      handle: accountHandle(key, c.handle, c.name),
      health: HEALTH[c.health_status],
      scheduled: c.scheduled_posts,
      needsReconnect: c.status === 'needs_reconnect' || c.connection?.status === 'needs_reconnect',
    };
  });
}

export function buildShellSession(input: {
  accounts: ApiChannel[];
  unhealthyScheduledPosts: ApiUnhealthyScheduledPosts;
  posts: ApiPost[];
  postsTotal: number;
  templates: ApiTemplateSummary[];
  notifications: ApiNotification[];
  billedTo: string | null;
}): ShellSessionData {
  const requestedAt = new Date();

  return {
    accounts: toHomeAccounts(input.accounts),
    unhealthyScheduledPosts: {
      needsReconnect: input.unhealthyScheduledPosts.needs_reconnect,
      lostAccess: input.unhealthyScheduledPosts.lost_access,
    },
    postsCount: input.postsTotal,
    posts: toPaletteRows(input.posts),
    templates: input.templates.map((t) => ({ id: t.id, name: t.name, category: t.category ? capitalize(t.category) : 'Other' })),
    notifications: input.notifications.flatMap((n) => toShellNotification(n, requestedAt) ?? []),
    billedTo: input.billedTo,
  };
}

/** Slim projections for the ⌘K palette; the full rows never reach the client. */
function toPaletteRows(posts: ApiPost[]): ShellPost[] {
  return [...posts]
    .sort((a, b) => Date.parse(b.scheduled_for ?? b.updated_at) - Date.parse(a.scheduled_for ?? a.updated_at))
    .slice(0, 100)
    .map((p) => ({
      id: p.id,
      title: firstLine(p.content) || 'Untitled',
      platform: platformKey(p.targets[0]?.platform ?? 'twitter'),
      status: p.status,
      when: p.scheduled_for ? new Date(p.scheduled_for).toLocaleDateString('en-US', { month: 'short', day: 'numeric' }) : 'Draft',
    }));
}

function toShellNotification(n: ApiNotification, today: Date): ShellNotification | null {
  const when = relativeWhen(n.created_at, today);
  const data = n.data;

  switch (n.type) {
    case 'post.publish_failed':
      return { id: n.id, when, tone: 'danger', href: `/dashboard/posts/${String(data.post_id)}`, text: `“${String(data.excerpt ?? '')}” was not published everywhere.` };
    case 'social_account.reconnect_required': {
      const key = platformKey(String(data.platform));
      const handle = accountHandle(key, (data.account_username as string | null) ?? null, null);
      return { id: n.id, when, tone: 'warning', href: '/dashboard/accounts', text: `Reconnect ${platformName(key)} ${handle} to keep publishing.` };
    }
    case 'billing.trial_ending':
      return { id: n.id, when, tone: 'warning', href: '/dashboard/billing', text: TRIAL_TEXT[String(data.stage)] ?? 'Your free trial is ending.' };
    case 'billing.payment_action_required':
      return { id: n.id, when, tone: 'danger', href: '/dashboard/billing', text: 'Your bank needs you to confirm your payment.' };
    case 'webhook.endpoint_failed':
      return null;
    default:
      return null;
  }
}

const TRIAL_TEXT: Record<string, string> = {
  '7_days': 'Your free trial ends in 7 days.',
  '1_day': 'Your free trial ends tomorrow.',
  ended: 'Your free trial has ended. Subscribe to keep publishing.',
};

function relativeWhen(iso: string, today: Date): string {
  const d = new Date(iso);
  const sameDay = d.toDateString() === today.toDateString();
  const time = d.toLocaleTimeString('en-US', { hour: '2-digit', minute: '2-digit', hour12: false });
  return `${sameDay ? 'Today' : d.toLocaleDateString('en-US', { month: 'short', day: 'numeric' })} · ${time}`;
}

function firstLine(content: string): string {
  return content.split('\n')[0].slice(0, 60);
}

function capitalize(value: string): string {
  return value.charAt(0).toUpperCase() + value.slice(1);
}
