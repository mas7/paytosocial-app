import { notFound, redirect } from 'next/navigation';

import Banners from '@/app/dashboard/Banners';
import { fetchChannels, fetchPost, fetchTeam } from '@/lib/api/queries';
import { getDashboardContext, workspaceRequiredPath } from '@/lib/dashboard-context';
import { toPostRow } from '@/lib/post-row';

import PostDetail from './PostDetail';

export const dynamic = 'force-dynamic';

export default async function PostDetailPage({ params }: { params: Promise<{ id: string }> }) {
  const [{ id }, ctx] = await Promise.all([params, getDashboardContext()]);
  const ws = ctx.workspace;
  if (!ws) redirect(workspaceRequiredPath(ctx.platformPermissions));

  const [post, accounts, team] = await Promise.all([
    fetchPost(ws.id, id),
    fetchChannels(ws.id),
    // Only names who wrote the post; the page still loads without it.
    fetchTeam(ws.id).catch(() => null),
  ]);
  if (!post) notFound();

  return (
    <>
      <Banners />
      <PostDetail post={toPostRow(post, accounts, team?.members ?? [])} />
    </>
  );
}
