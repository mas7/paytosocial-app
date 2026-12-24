import { redirect } from 'next/navigation';

import type { ApiChannel, ApiConnection } from '@/lib/api/contracts';
import { fetchChannels, fetchConnections } from '@/lib/api/queries';
import { apiServer } from '@/lib/api/server';
import { getDashboardContext, workspaceRequiredPath } from '@/lib/dashboard-context';
import { accountHandle, channelKindLabel, platformKey } from '@/lib/platform-key';

import PageHeader from '../PageHeader';
import AccountsClient, { type AccountDto, type ConnectablePlatform, type LoginOption } from './AccountsClient';

export const dynamic = 'force-dynamic';

const DAY = 24 * 60 * 60 * 1000;
const HEALTH = { healthy: 'ok', needs_attention: 'warn', disconnected: 'down' } as const;

function usedLabel(iso: string | undefined, now: number) {
  if (!iso) return 'never used';
  const days = Math.floor((now - Date.parse(iso)) / DAY);
  if (days <= 0) return 'used today';
  if (days === 1) return 'used yesterday';
  if (days < 30) return `used ${days}d ago`;
  return `used ${new Date(iso).toLocaleDateString('en-US', { month: 'short', day: 'numeric' })}`;
}

/** Why the channel cannot publish until someone acts: it lost access, or it or its login must be reconnected. */
function issueOf(c: ApiChannel): AccountDto['issue'] {
  if (c.status === 'lost_access') return 'lost_access';
  if (c.status === 'needs_reconnect' || c.connection?.status === 'needs_reconnect') return 'needs_reconnect';
  return null;
}

/** One channel card. Health comes from the API (same rule as the shell's nav dot and banners). Never ships tokens. */
function toDto(c: ApiChannel): AccountDto {
  const now = Date.now();
  const key = platformKey(c.platform);
  const tokenDaysLeft = c.token_expires_at ? Math.ceil((Date.parse(c.token_expires_at) - now) / DAY) : null;
  return {
    id: c.id,
    platform: key,
    handle: accountHandle(key, c.handle, c.name),
    name: c.name,
    kind: channelKindLabel(c.kind),
    avatarUrl: c.avatar_url,
    health: HEALTH[c.health_status],
    tokenDaysLeft,
    lastUsed: c.last_post_at,
    used: usedLabel(c.last_post_at ?? undefined, now),
    scheduled: c.scheduled_posts,
    issue: issueOf(c),
    connection: c.connection ? { id: c.connection.id, name: c.connection.name, provider: c.connection.provider } : null,
  };
}

/** A login, with every channel it reaches for the removal confirmation (including any this page does not show). */
function toLogin(c: ApiConnection): LoginOption {
  return {
    id: c.id,
    name: c.name,
    avatarUrl: c.avatar_url,
    provider: c.provider,
    platforms: c.platforms.map(platformKey),
    channels: (c.channels ?? []).map((ch) => {
      const key = platformKey(ch.platform);
      return { id: ch.id, platform: key, kind: channelKindLabel(ch.kind), name: ch.name, handle: ch.handle, scheduled: ch.scheduled_posts };
    }),
  };
}

export default async function AccountsPage() {
  const ctx = await getDashboardContext();
  const ws = ctx.workspace;
  if (!ws) redirect(workspaceRequiredPath(ctx.platformPermissions));

  const [rows, connections, offered] = await Promise.all([
    fetchChannels(ws.id),
    fetchConnections(ws.id),
    apiServer<{ data: { platforms: { platform: string; connectable: boolean }[] } }>(`/api/v1/workspaces/${ws.id}/social-accounts/platforms`),
  ]);
  const platforms: ConnectablePlatform[] = offered.data.platforms.map((p) => ({ platform: platformKey(p.platform), connectable: p.connectable }));
  const accounts = rows.map(toDto);
  const logins: LoginOption[] = connections.map(toLogin);

  const networks = new Set(accounts.map((a) => a.platform)).size;

  return (
    <>
      <PageHeader
        title="Accounts"
        subline={
          accounts.length
            ? `${accounts.length} channel${accounts.length === 1 ? '' : 's'} across ${networks} network${networks === 1 ? '' : 's'}`
            : 'No channels connected yet'
        }
      />
      <AccountsClient accounts={accounts} logins={logins} workspaceId={ws.id} platforms={platforms} />
    </>
  );
}
