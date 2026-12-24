import { redirect } from 'next/navigation';

import { fetchChannels, fetchPost, fetchPosts, fetchTemplates } from '@/lib/api/queries';
import { getDashboardContext, workspaceRequiredPath } from '@/lib/dashboard-context';
import { platformKey } from '@/lib/platform-key';

import ComposerClient, { type ComposerInitial } from './ComposerClient';
import { composerInitialFromPost, scheduledDays, toComposerAccounts, toComposerTemplates } from './composer-data';

export const dynamic = 'force-dynamic';

/** Posts in these states can no longer change (Laravel refuses the update). */
const LOCKED = ['publishing', 'published', 'partially_published'];

type Search = Record<string, string | string[] | undefined>;
const one = (v: string | string[] | undefined) => (Array.isArray(v) ? v[0] : v);

export default async function NewPostPage({ searchParams }: { searchParams: Promise<Search> }) {
  const [ctx, params] = await Promise.all([getDashboardContext(), searchParams]);
  const ws = ctx.workspace;
  if (!ws) redirect(workspaceRequiredPath(ctx.platformPermissions));
  if (!ctx.can('create_post')) redirect('/dashboard/posts');

  const editId = one(params.edit);
  const [channels, templateRows, scheduledPosts, editing] = await Promise.all([
    fetchChannels(ws.id),
    fetchTemplates(ws.id),
    fetchPosts(ws.id, 'filter[status]=scheduled&limit=100&sort=scheduled_for'),
    editId ? fetchPost(ws.id, editId) : null,
  ]);
  if (editId && (!editing || LOCKED.includes(editing.status))) redirect('/dashboard/posts');

  const accounts = toComposerAccounts(channels);
  const account = one(params.account);
  let initial: ComposerInitial = {
    accountIds: account ? [account] : undefined,
    text: one(params.content),
    scheduledFor: one(params.scheduledFor),
  };

  const template = templateRows.find((t) => t.id === one(params.template));
  if (template) {
    initial.text = template.content;
    const keys = (template.platforms ?? []).map(platformKey);
    const matching = accounts.filter((a) => keys.includes(a.platform) && a.health !== 'down').map((a) => a.id);
    if (!initial.accountIds && matching.length) initial.accountIds = matching;
  }

  if (editing) initial = composerInitialFromPost(editing);

  return (
    <ComposerClient
      workspaceId={ws.id}
      editId={editId}
      accounts={accounts}
      templates={toComposerTemplates(templateRows)}
      scheduled={scheduledDays(scheduledPosts.posts)}
      initial={initial}
    />
  );
}
