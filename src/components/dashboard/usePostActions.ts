'use client';

import { useCallback, useState } from 'react';

import { useRouter } from 'next/navigation';

import { useDashboard } from '@/app/dashboard/DashboardContext';
import { useToast } from '@/components/ds';
import { PLATFORM_NAMES } from '@/components/sections/hero-plan/platforms';
import { apiBrowser } from '@/lib/api/browser';
import { ApiError } from '@/lib/api/errors';
import { type PostRowDto, type PostTargetDto, fmtDateTime, isLocked, networksLabel } from '@/lib/post-row';

const DAY = 864e5;

/** The API's reason when it refused; undefined when it never answered. */
function reason(error: unknown): string | undefined {
  return error instanceof ApiError && error.status !== 0 ? (error.firstFieldError() ?? error.message) : undefined;
}

async function attempt(call: () => Promise<unknown>): Promise<{ ok: true } | { ok: false; reason?: string }> {
  try {
    await call();
    return { ok: true };
  } catch (error) {
    return { ok: false, reason: reason(error) };
  }
}

/** Real mutations for a post row: delete, reschedule, publish/retry, duplicate, resolve. Toasts on every outcome, refreshes the route. */
export function usePostActions() {
  const router = useRouter();
  const toast = useToast();
  const { workspace } = useDashboard();
  const [busy, setBusy] = useState<string | null>(null);
  const base = `/api/v1/workspaces/${workspace?.id}`;

  const patchSchedule = useCallback(
    (p: PostRowDto, when: Date) => attempt(() => apiBrowser.patch(`${base}/posts/${p.id}`, { scheduled_for: when.toISOString() })),
    [base]
  );

  /** Move a post by `days`; drafts without a slot start from now. */
  const move = useCallback(
    async (p: PostRowDto, days: number) => {
      const start = p.scheduledFor ? Date.parse(p.scheduledFor) : Date.now();
      const when = new Date(Math.max(start + days * DAY, Date.now() + 36e5));
      setBusy(p.id);
      const done = await patchSchedule(p, when);
      setBusy(null);
      if (done.ok) {
        toast({ tone: 'success', title: `Moved to ${fmtDateTime(when.toISOString())}`, description: p.title });
        router.refresh();
      } else toast({ tone: 'error', title: "Couldn't reschedule", description: done.reason ?? 'Try again in a moment.' });
      return done.ok;
    },
    [patchSchedule, router, toast]
  );

  const moveMany = useCallback(
    async (posts: PostRowDto[], days: number) => {
      const movable = posts.filter((p) => p.status === 'draft' || p.status === 'scheduled');
      const results = await Promise.all(
        movable.map((p) => {
          const start = p.scheduledFor ? Date.parse(p.scheduledFor) : Date.now();
          return patchSchedule(p, new Date(Math.max(start + days * DAY, Date.now() + 36e5)));
        })
      );
      const n = results.filter((r) => r.ok).length;
      const skipped = posts.length - movable.length;
      if (n)
        toast({
          tone: 'success',
          title: `${n} post${n === 1 ? '' : 's'} moved +${days === 7 ? '1 week' : `${days} days`}`,
          description: skipped ? `${skipped} published or failed post${skipped === 1 ? '' : 's'} left as is.` : undefined,
        });
      else toast({ tone: 'error', title: 'Nothing was moved', description: 'Only drafts and scheduled posts can move.' });
      router.refresh();
    },
    [patchSchedule, router, toast]
  );

  const remove = useCallback(
    async (p: PostRowDto) => {
      setBusy(p.id);
      const done = await attempt(() => apiBrowser.delete(`${base}/posts/${p.id}`));
      setBusy(null);
      if (done.ok) {
        toast({ tone: 'success', title: `Deleted “${p.title}”`, description: 'Removed from your schedule.' });
        router.refresh();
      } else toast({ tone: 'error', title: "Couldn't delete", description: done.reason ?? 'Published posts stay on the record.' });
      return done.ok;
    },
    [base, router, toast]
  );

  const removeMany = useCallback(
    async (posts: PostRowDto[]) => {
      const ids = posts.filter((p) => !isLocked(p)).map((p) => p.id);
      const kept = posts.length - ids.length;
      const done = ids.length
        ? await attempt(() => apiBrowser.post(`${base}/posts/bulk-delete`, { post_ids: ids }))
        : { ok: false as const, reason: undefined };
      if (done.ok)
        toast({
          tone: 'success',
          title: `${ids.length} post${ids.length === 1 ? '' : 's'} deleted`,
          description: kept ? `${kept} published post${kept === 1 ? '' : 's'} kept.` : 'Removed from your schedule.',
        });
      else
        toast({
          tone: 'error',
          title: "Couldn't delete",
          description: done.reason ?? (ids.length ? 'Try again in a moment.' : 'Published posts stay on the record.'),
        });
      router.refresh();
      return done.ok;
    },
    [base, router, toast]
  );

  /** Publish now / Retry: queues every account that has not gone live yet. */
  const publish = useCallback(
    async (p: PostRowDto) => {
      setBusy(p.id);
      const done = await attempt(() => apiBrowser.post(`${base}/posts/${p.id}/publish`));
      setBusy(null);
      if (done.ok)
        toast({ tone: 'success', title: 'Publishing', description: `${p.title} · ${networksLabel(p)}. Each account shows its result on the post.` });
      else toast({ tone: 'error', title: "Couldn't publish", description: done.reason ?? 'Check the account connection and try again.' });
      router.refresh();
      return done.ok;
    },
    [base, router, toast]
  );

  /** Retry some failed channels and leave the rest as they are. */
  const retry = useCallback(
    async (p: PostRowDto, targets: PostTargetDto[]) => {
      const names = [...new Set(targets.map((t) => PLATFORM_NAMES[t.platform]))].join(' and ');
      setBusy(p.id);
      const done = await attempt(() => apiBrowser.post(`${base}/posts/${p.id}/publish`, { target_ids: targets.map((t) => t.id) }));
      setBusy(null);
      if (done.ok) toast({ tone: 'success', title: `Retrying ${names}`, description: `${p.title}. The channel shows its result when it's done.` });
      else toast({ tone: 'error', title: `Couldn't retry ${names}`, description: done.reason ?? 'Check the channel connection and try again.' });
      router.refresh();
      return done.ok;
    },
    [base, router, toast]
  );

  /** A copy to the same channels on the same slot next week (at least an hour out). */
  const duplicate = useCallback(
    async (p: PostRowDto) => {
      const start = p.scheduledFor ?? p.publishedAt;
      const when = new Date(Math.max((start ? Date.parse(start) : Date.now()) + 7 * DAY, Date.now() + 36e5));
      setBusy(p.id);
      const done = await attempt(() =>
        apiBrowser.post(`${base}/posts`, {
          content: p.body,
          media_urls: p.mediaUrls,
          targets: p.targets.map((t) =>
            Object.keys(t.settings).length
              ? { channel_id: t.accountId, platform_settings: t.settings }
              : { channel_id: t.accountId }
          ),
          scheduled_for: when.toISOString(),
        })
      );
      setBusy(null);
      if (done.ok) {
        toast({ tone: 'success', title: 'Duplicated', description: `Scheduled for ${fmtDateTime(when.toISOString())}` });
        router.refresh();
      } else toast({ tone: 'error', title: "Couldn't duplicate", description: done.reason ?? 'Try again in a moment.' });
      return done.ok;
    },
    [base, router, toast]
  );

  /** Settle an unknown outcome after checking the account: it went live, or it did not (then it can be retried). */
  const resolve = useCallback(
    async (p: PostRowDto, t: PostTargetDto, outcome: 'published' | 'not_published') => {
      setBusy(p.id);
      const done = await attempt(() => apiBrowser.post(`${base}/publishing-targets/${t.id}/resolve`, { outcome }));
      setBusy(null);
      if (done.ok) {
        toast({
          tone: 'success',
          title: outcome === 'published' ? 'Marked as live' : 'Marked as not published',
          description: outcome === 'published' ? t.accountHandle : `${t.accountHandle} can be retried now.`,
        });
        router.refresh();
      } else toast({ tone: 'error', title: "Couldn't update the post", description: done.reason ?? 'Try again in a moment.' });
      return done.ok;
    },
    [base, router, toast]
  );

  return { busy, move, moveMany, remove, removeMany, publish, retry, duplicate, resolve };
}
