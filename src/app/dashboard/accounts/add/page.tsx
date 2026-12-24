import { redirect } from 'next/navigation';

import { fetchConnections } from '@/lib/api/queries';
import { getDashboardContext, workspaceRequiredPath } from '@/lib/dashboard-context';

import AddChannelsClient from './AddChannelsClient';

export const dynamic = 'force-dynamic';

type Search = Record<string, string | string[] | undefined>;
const one = (v: string | string[] | undefined) => (Array.isArray(v) ? v[0] : v);

/** The pick screen OAuth sends Facebook, Instagram and LinkedIn logins to: `?connection=<id>&platform=<platform>`. */
export default async function AddChannelsPage({ searchParams }: { searchParams: Promise<Search> }) {
  const [ctx, params] = await Promise.all([getDashboardContext(), searchParams]);
  const ws = ctx.workspace;
  if (!ws) redirect(workspaceRequiredPath(ctx.platformPermissions));

  const connection = one(params.connection);
  const platform = one(params.platform);
  if (!ctx.can('connect_account') || !connection || !platform) redirect('/dashboard/accounts');

  // Whose login this is, for the subline; the pick list itself is read live by the client.
  const login = (await fetchConnections(ws.id)).find((c) => c.id === connection);

  return <AddChannelsClient workspaceId={ws.id} connectionId={connection} platform={platform} loginName={login?.name ?? null} />;
}
