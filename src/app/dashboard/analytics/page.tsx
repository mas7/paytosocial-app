import type { Metadata } from 'next';
import { redirect } from 'next/navigation';

import { fetchChannels, fetchOutcomes, fetchPreferences } from '@/lib/api/queries';
import { getDashboardContext, workspaceRequiredPath } from '@/lib/dashboard-context';
import { platformKey } from '@/lib/platform-key';

import AnalyticsClient, { type AnalyticsData, type PostEvent, type Range } from './AnalyticsClient';

export const metadata: Metadata = { title: 'Analytics - PayToSocial' };
export const dynamic = 'force-dynamic';

const DAY = 24 * 60 * 60 * 1000;
const DAYS: Record<Exclude<Range, 'custom'>, number> = { '7d': 7, '30d': 30, '90d': 90 };

function window_(range: Range, now: Date, start?: string, end?: string) {
  if (
    range === 'custom' &&
    start &&
    end &&
    !Number.isNaN(Date.parse(start)) &&
    !Number.isNaN(Date.parse(end))
  ) {
    const s = new Date(start);
    const e = new Date(end);
    e.setHours(23, 59, 59, 999);
    return { start: s, end: e, days: Math.max(1, Math.round((e.getTime() - s.getTime()) / DAY)) };
  }
  const days = DAYS[range === 'custom' ? '30d' : range];
  return { start: new Date(now.getTime() - (days - 1) * DAY), end: now, days };
}

export default async function AnalyticsPage({
  searchParams,
}: {
  searchParams: Promise<{ range?: string; start?: string; end?: string }>;
}) {
  const ctx = await getDashboardContext();
  const ws = ctx.workspace;
  if (!ws) redirect(workspaceRequiredPath(ctx.platformPermissions));

  const params = await searchParams;
  const requestedAt = new Date();
  const range: Range =
    params.range === '7d' || params.range === '90d' || params.range === 'custom'
      ? params.range
      : '30d';
  const { start, end, days } = window_(range, requestedAt, params.start, params.end);

  const [outcomes, accounts, prefs] = await Promise.all([
    fetchOutcomes(ws.id, start, end),
    ctx.role === 'owner' ? fetchChannels(ws.id) : [],
    fetchPreferences(),
  ]);

  const events: PostEvent[] = outcomes.map((e) => ({ t: e.t, kind: e.kind, platform: platformKey(e.platform) }));
  const system =
    ctx.role === 'owner'
      ? {
          down: accounts.filter((a) => a.health_status === 'disconnected').length,
          warn: accounts.filter((a) => a.health_status === 'needs_attention').length,
        }
      : null;

  const data: AnalyticsData = {
    range,
    days,
    start: start.toISOString(),
    end: end.toISOString(),
    events,
    // Laravel answers UTC until a zone is chosen; the browser's zone is the better default then.
    tz: prefs.timezone === 'UTC' ? null : prefs.timezone,
    system,
  };

  return <AnalyticsClient data={data} />;
}
