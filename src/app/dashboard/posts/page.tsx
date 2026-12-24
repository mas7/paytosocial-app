import { redirect } from 'next/navigation';

import PageHeader from '@/app/dashboard/PageHeader';
import { Button } from '@/components/ds';
import { fetchChannels, fetchPosts, fetchTeam } from '@/lib/api/queries';
import { getDashboardContext, workspaceRequiredPath } from '@/lib/dashboard-context';
import { toPostRow } from '@/lib/post-row';

import PostsTable from './PostsTable';

export const dynamic = 'force-dynamic';

export default async function PostsPage({ searchParams }: { searchParams: Promise<{ status?: string }> }) {
  const ctx = await getDashboardContext();
  const ws = ctx.workspace;
  if (!ws) redirect(workspaceRequiredPath(ctx.platformPermissions));

  const [{ status }, { posts, pagination }, accounts, team] = await Promise.all([
    searchParams,
    fetchPosts(ws.id),
    fetchChannels(ws.id),
    // Only names who wrote each post; the list still loads without it.
    fetchTeam(ws.id).catch(() => null),
  ]);

  const rows = posts.map((p) => toPostRow(p, accounts, team?.members ?? []));

  const now = new Date();
  const publishedThisMonth = rows.filter((p) => {
    if ((p.status !== 'published' && p.status !== 'partial') || !p.publishedAt) return false;
    const d = new Date(p.publishedAt);
    return d.getFullYear() === now.getFullYear() && d.getMonth() === now.getMonth();
  }).length;
  // The list shows the 100 most recently changed posts; say so when there are more.
  const shown = pagination.total > rows.length ? `latest ${rows.length} of ${pagination.total} posts` : `${rows.length} post${rows.length === 1 ? '' : 's'}`;

  return (
    <>
      <PageHeader
        title="Posts"
        subline={`${shown} · ${publishedThisMonth} published this month`}
        actions={ctx.role !== 'viewer' && <Button href="/dashboard/posts/new">New post</Button>}
      />
      <PostsTable posts={rows} initialStatus={status} />
    </>
  );
}
