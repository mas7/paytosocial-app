'use client';

import { useMemo, useState, useSyncExternalStore } from 'react';

import Link from 'next/link';
import { useRouter } from 'next/navigation';

import { Calendar, Modal, PlatformIcon, Skeleton, useToast, type CalendarPost } from '@/components/ds';
import { apiBrowser } from '@/lib/api/browser';

import { useDashboard } from '../DashboardContext';
import styles from './calendar.module.css';
import { type PostDto, toCalendarPost } from './dto';

/** Dates render in the browser's timezone, which the server can't know: mount first, then paint. */
const noop = () => () => {};
export const useMounted = () =>
  useSyncExternalStore(
    noop,
    () => true,
    () => false
  );

/** 09:00 local on the given day, as an ISO string for the composer. */
const nineAm = (d: Date) => new Date(d.getFullYear(), d.getMonth(), d.getDate(), 9, 0, 0).toISOString();

/** Full calendar page body. `compact` renders the home variant (2 chips, "Open calendar" link). */
export default function CalendarClient({ posts: initial, compact }: { posts: PostDto[]; compact?: boolean }) {
  const { canPost, workspace } = useDashboard();
  const router = useRouter();
  const toast = useToast();
  const [posts, setPosts] = useState(initial);
  const [moreDay, setMoreDay] = useState<Date | null>(null);
  const mounted = useMounted();

  const calPosts = useMemo(() => posts.map(toCalendarPost), [posts]);
  const byId = useMemo(() => new Map(posts.map((p) => [p.id, p])), [posts]);

  const patchWhen = (id: string, when: string) => setPosts((ps) => ps.map((p) => (p.id === id ? { ...p, when } : p)));

  const move = async (id: CalendarPost['id'], day: Date) => {
    const p = byId.get(String(id));
    if (!p) return;
    if (p.status !== 'draft' && p.status !== 'scheduled') {
      toast({ title: 'Only drafts and scheduled posts can move', tone: 'error' });
      return;
    }
    const old = new Date(p.when);
    const next = new Date(day.getFullYear(), day.getMonth(), day.getDate(), old.getHours(), old.getMinutes());
    if (next.getTime() < Date.now() + 5 * 60_000) {
      toast({ title: "Can't move a post into the past", tone: 'error' });
      return;
    }
    const prev = p.when;
    patchWhen(p.id, next.toISOString());
    const moved = await apiBrowser
      .patch(`/api/v1/workspaces/${workspace?.id}/posts/${p.id}`, { scheduled_for: next.toISOString() })
      .then(() => true, () => false);
    if (!moved) {
      patchWhen(p.id, prev);
      toast({ title: "Couldn't move the post", description: 'Nothing changed. Try again.', tone: 'error' });
      return;
    }
    router.refresh();
  };

  const moreList = moreDay
    ? posts
        .filter((p) => {
          const d = new Date(p.when);
          return d.getFullYear() === moreDay.getFullYear() && d.getMonth() === moreDay.getMonth() && d.getDate() === moreDay.getDate();
        })
        .sort((a, b) => a.when.localeCompare(b.when))
    : [];

  if (!mounted) return <Skeleton height={compact ? 520 : 760} radius={8} />;

  return (
    <div className={styles.wrap}>
      <Calendar
        posts={calPosts}
        canPost={canPost}
        compact={compact}
        platformFilter={!compact}
        toolbarAction={
          compact ? (
            <Link href="/dashboard/calendar" className={styles.openLink}>
              Open calendar
            </Link>
          ) : undefined
        }
        onSelect={(id) => router.push(`/dashboard/posts/${id}`)}
        onCreate={(d) => router.push(d ? `/dashboard/posts/new?scheduledFor=${encodeURIComponent(nineAm(d))}` : '/dashboard/posts/new')}
        onMove={canPost ? move : undefined}
        onMore={setMoreDay}
      />
      {posts.length === 0 && (
        <div className={styles.emptyOverlay}>
          <div className={styles.emptyCard}>
            <b>Nothing scheduled yet</b>
            {canPost ? "Click any day to schedule your first post." : 'Nothing has been scheduled in this workspace yet.'}
          </div>
        </div>
      )}
      <Modal
        open={moreDay !== null}
        onClose={() => setMoreDay(null)}
        title={moreDay?.toLocaleDateString('en-US', { weekday: 'long', month: 'short', day: 'numeric' }) ?? ''}
        description={`${moreList.length} posts`}
      >
        <div className={styles.dayList}>
          {moreList.map((p) => (
            <Link key={p.id} href={`/dashboard/posts/${p.id}`} className={styles.dayRow}>
              <span className={styles.dayTime}>
                {new Date(p.when).toLocaleTimeString('en-US', { hour: '2-digit', minute: '2-digit', hour12: false })}
              </span>
              <PlatformIcon platform={p.platform} size={20} />
              <span className={styles.dayTitle}>{p.title}</span>
              <span className={styles.dayMeta}>{p.status === 'failed' ? 'Failed' : p.status}</span>
            </Link>
          ))}
        </div>
      </Modal>
    </div>
  );
}
