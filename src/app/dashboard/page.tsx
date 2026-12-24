import { redirect } from 'next/navigation';

import { fetchChannels, fetchPosts } from '@/lib/api/queries';
import { getDashboardContext, workspaceRequiredPath } from '@/lib/dashboard-context';

import HomeClient from './HomeClient';
import PageHeader from './PageHeader';
import { toPostDtosFromApi } from './calendar/dto';
import { toHomeAccounts } from './shell-session';

export const dynamic = 'force-dynamic';

export default async function DashboardPage() {
  const ctx = await getDashboardContext();
  const ws = ctx.workspace;
  if (!ws) redirect(workspaceRequiredPath(ctx.platformPermissions));

  // Same requests as the layout's; the API answers both, and the page stays self-contained.
  const [{ posts }, accounts] = await Promise.all([fetchPosts(ws.id), fetchChannels(ws.id)]);
  const homeAccounts = toHomeAccounts(accounts);

  const now = new Date();
  const name = (ctx.user.name || ctx.user.email.split('@')[0]).trim();
  const first = name.split(/\s+/)[0];
  const down = homeAccounts.filter((a) => a.health === 'down').length;
  const scheduled = posts.filter((p) => p.status === 'scheduled').length;
  const subline = `${now.toLocaleDateString('en-US', { weekday: 'long', month: 'short', day: 'numeric' })} · ${scheduled} scheduled · ${
    down ? `${down} account${down === 1 ? ' needs' : 's need'} you` : 'all accounts healthy'
  }`;

  return (
    <>
      <PageHeader title={posts.length ? `Good morning, ${first}.` : `Welcome, ${name}.`} subline={subline} />
      <HomeClient posts={toPostDtosFromApi(posts, accounts)} accounts={homeAccounts} />
    </>
  );
}
