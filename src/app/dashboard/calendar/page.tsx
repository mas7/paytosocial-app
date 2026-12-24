import { redirect } from 'next/navigation';

import { fetchChannels, fetchPosts } from '@/lib/api/queries';
import { getDashboardContext, workspaceRequiredPath } from '@/lib/dashboard-context';

import PageHeader from '../PageHeader';
import CalendarClient from './CalendarClient';
import { toPostDtosFromApi } from './dto';

export const dynamic = 'force-dynamic';

export default async function CalendarPage() {
  const ctx = await getDashboardContext();
  const ws = ctx.workspace;
  if (!ws) redirect(workspaceRequiredPath(ctx.platformPermissions));

  const [{ posts }, accounts] = await Promise.all([fetchPosts(ws.id), fetchChannels(ws.id)]);

  return (
    <>
      <PageHeader title="Calendar" subline="Drag a post to move it. Click an empty day to schedule." />
      <CalendarClient posts={toPostDtosFromApi(posts, accounts)} />
    </>
  );
}
