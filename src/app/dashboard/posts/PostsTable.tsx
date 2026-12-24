'use client';

import { type MouseEvent, useState } from 'react';

import Link from 'next/link';
import { useRouter } from 'next/navigation';

import { useDashboard } from '@/app/dashboard/DashboardContext';
import { useMounted } from '@/app/dashboard/calendar/CalendarClient';
import { usePostActions } from '@/components/dashboard/usePostActions';
import { inFlight, useRefreshWhilePublishing } from '@/components/dashboard/useRefreshWhilePublishing';
import { Avatar, Button, Checkbox, Menu, type MenuItem, Modal, PlatformIcon } from '@/components/ds';
import type { ChipStatus } from '@/components/ds/StatusChip';
import { PLATFORM_NAMES } from '@/components/sections/hero-plan/platforms';
import { PLATFORM_KEYS } from '@/lib/platform-key';
import { type PostRowDto, type PostTargetDto, fmtDay, fmtTime, isLocked, isVideoUrl, postOrder, statusLabel } from '@/lib/post-row';

import FilterMenu from './FilterMenu';
import styles from './posts.module.css';

const STATUS_OPTIONS: { value: ChipStatus; label: string }[] = [
  { value: 'failed', label: 'Failed' },
  { value: 'partial', label: 'Partly published' },
  { value: 'publishing', label: 'Publishing' },
  { value: 'scheduled', label: 'Scheduled' },
  { value: 'draft', label: 'Draft' },
  { value: 'published', label: 'Published' },
];

const initials = (name: string) =>
  name
    .split(/\s+/)
    .filter(Boolean)
    .slice(0, 2)
    .map((w) => w[0]?.toUpperCase())
    .join('');

const failedTargets = (p: PostRowDto) => p.targets.filter((t) => t.status === 'failed');
const networkList = (targets: PostTargetDto[]) => {
  const names = [...new Set(targets.map((t) => PLATFORM_NAMES[t.platform]))];
  return names.length < 3 ? names.join(' and ') : `${names.slice(0, -1).join(', ')} and ${names.at(-1)}`;
};

/** What the row says under the title: why it failed, else the rest of the text, else where it goes. */
function secondLine(p: PostRowDto): { text: string; problem: boolean } {
  const problem = p.targets.find((t) => t.status === 'failed' || t.status === 'reconciliation_required');
  if (problem)
    return { text: `${PLATFORM_NAMES[problem.platform]}: ${problem.errorMessage ?? 'Publishing could not be confirmed.'}`, problem: true };
  const lines = p.body.split('\n').filter((l) => l.trim());
  const rest = lines.slice(1).join(' ').trim();
  return { text: rest || p.targets.map((t) => t.accountName).join(', '), problem: false };
}

/** "Today" over "9:00 AM". Rendered after mount: it depends on the browser's clock and time zone. */
function When({ iso }: { iso: string }) {
  const mounted = useMounted();
  if (!mounted) return null;
  return (
    <span className={styles.when}>
      <span>{fmtDay(iso)}</span>
      <span className={styles.time}>{fmtTime(iso)}</span>
    </span>
  );
}

function Channels({ targets }: { targets: PostTargetDto[] }) {
  const shown = targets.slice(0, 4);
  return (
    <span className={styles.channels}>
      {shown.map((t) => {
        const outcome = t.status === 'published' ? 'live' : t.status === 'failed' ? 'failed' : null;
        const tip = `${PLATFORM_NAMES[t.platform]} · ${t.accountName}${outcome ? ` · ${outcome}` : ''}`;
        return (
          <span key={t.id} className={styles.channel} title={tip}>
            <PlatformIcon platform={t.platform} size={24} round />
            {outcome && <span className={`${styles.channelDot} ${outcome === 'live' ? styles.dotLive : styles.dotFailed}`} aria-hidden="true" />}
          </span>
        );
      })}
      {targets.length > shown.length && <span className={styles.more}>+{targets.length - shown.length}</span>}
    </span>
  );
}

export function PostStatus({ post }: { post: PostRowDto }) {
  return <span className={`${styles.status} ${styles[`st_${post.status}`] ?? ''}`}>{statusLabel(post)}</span>;
}

export default function PostsTable({ posts, initialStatus = '' }: { posts: PostRowDto[]; initialStatus?: string }) {
  const { canPost } = useDashboard();
  const router = useRouter();
  const a = usePostActions();
  const [q, setQ] = useState('');
  const [statuses, setStatuses] = useState<string[]>(() => (STATUS_OPTIONS.some((o) => o.value === initialStatus) ? [initialStatus] : []));
  const [channels, setChannels] = useState<string[]>([]);
  const [selected, setSelected] = useState<Set<string>>(() => new Set());
  const [confirm, setConfirm] = useState<PostRowDto[] | null>(null);
  useRefreshWhilePublishing(inFlight(posts));

  const needle = q.trim().toLowerCase();
  const bySearch = (p: PostRowDto) =>
    !needle || `${p.body} ${p.targets.map((t) => `${t.accountName} ${t.accountHandle}`).join(' ')}`.toLowerCase().includes(needle);
  const byStatus = (p: PostRowDto) => !statuses.length || statuses.includes(p.status);
  const byChannel = (p: PostRowDto) => !channels.length || p.targets.some((t) => channels.includes(t.accountId));

  const rows = posts.filter((p) => bySearch(p) && byStatus(p) && byChannel(p)).sort(postOrder);

  // Each count says what ticking it would show, with the other filters as they are.
  const statusGroups = [
    {
      options: STATUS_OPTIONS.map((o) => ({ ...o, count: posts.filter((p) => p.status === o.value && bySearch(p) && byChannel(p)).length })).filter(
        (o) => o.count > 0 || statuses.includes(o.value) || o.value !== 'publishing'
      ),
    },
  ];
  const accounts = [...new Map(posts.flatMap((p) => p.targets).map((t) => [t.accountId, t])).values()].sort(
    (x, y) => PLATFORM_KEYS.indexOf(x.platform) - PLATFORM_KEYS.indexOf(y.platform) || x.accountName.localeCompare(y.accountName)
  );
  const channelGroups = [
    {
      options: accounts.map((t) => ({
        value: t.accountId,
        label: t.accountName,
        sub: PLATFORM_NAMES[t.platform],
        icon: <PlatformIcon platform={t.platform} size={20} round />,
        count: posts.filter((p) => p.targets.some((x) => x.accountId === t.accountId) && bySearch(p) && byStatus(p)).length,
      })),
    },
  ];

  const filtered = !!needle || statuses.length > 0 || channels.length > 0;
  const clearAll = () => (setQ(''), setStatuses([]), setChannels([]));
  const open = (p: PostRowDto) => router.push(`/dashboard/posts/${p.id}`);
  const chosen = posts.filter((p) => selected.has(p.id));
  const allOn = rows.length > 0 && rows.every((p) => selected.has(p.id));
  const someOn = !allOn && rows.some((p) => selected.has(p.id));
  const toggle = (id: string) =>
    setSelected((s) => {
      const next = new Set(s);
      if (next.has(id)) next.delete(id);
      else next.add(id);
      return next;
    });

  const menu = (p: PostRowDto): MenuItem[] => {
    const failed = failedTargets(p);
    const live = p.targets.filter((t) => t.status === 'published' && t.url);
    const items: MenuItem[] = [
      ...(failed.length ? [{ label: `Retry ${networkList(failed)}`, onSelect: () => void a.retry(p, failed) }] : []),
      ...(p.status === 'draft' ? [{ label: 'Schedule…', onSelect: () => router.push(`/dashboard/posts/new?edit=${p.id}`) }] : []),
      ...(p.status === 'scheduled'
        ? [
            { label: 'Edit', onSelect: () => router.push(`/dashboard/posts/new?edit=${p.id}`) },
            { label: 'Move to tomorrow', onSelect: () => void a.move(p, 1) },
          ]
        : []),
      'separator',
      ...live.map((t) => ({
        label: `View on ${PLATFORM_NAMES[t.platform]}`,
        icon: (
          <span aria-hidden="true">
            <PlatformIcon platform={t.platform} size={20} round />
          </span>
        ),
        onSelect: () => window.open(t.url as string, '_blank', 'noopener,noreferrer'),
      })),
      'separator',
      { label: 'Open details', onSelect: () => open(p) },
      { label: 'Duplicate', onSelect: () => void a.duplicate(p) },
      ...(!isLocked(p) ? ['separator' as const, { label: 'Delete', destructive: true, onSelect: () => setConfirm([p]) }] : []),
    ];
    return items.filter((it, i, all) => it !== 'separator' || (i > 0 && all[i - 1] !== 'separator' && i < all.length - 1));
  };

  const onRowClick = (e: MouseEvent<HTMLTableRowElement>, p: PostRowDto) => {
    if ((e.target as HTMLElement).closest('a, button, input, label')) return;
    open(p);
  };

  const statusChosen = STATUS_OPTIONS.filter((o) => statuses.includes(o.value)).map((o) => o.label);
  const channelChosen = accounts.filter((t) => channels.includes(t.accountId)).map((t) => t.accountName);

  return (
    <>
      <div className={styles.card}>
        {canPost && selected.size > 0 ? (
          <div className={`${styles.toolbar} ${styles.bulk}`} role="toolbar" aria-label="Selected posts">
            <span className={styles.bulkCount}>{selected.size} selected</span>
            <button type="button" className={styles.textBtn} onClick={() => void a.moveMany(chosen, 7)}>
              Move +1 week
            </button>
            <button type="button" className={styles.textBtn} onClick={() => void Promise.all(chosen.map((p) => a.duplicate(p)))}>
              Duplicate
            </button>
            <button type="button" className={`${styles.textBtn} ${styles.textDanger}`} onClick={() => setConfirm(chosen)}>
              Delete
            </button>
            <button type="button" className={`${styles.textBtn} ${styles.textQuiet} ${styles.end}`} onClick={() => setSelected(new Set())}>
              Cancel
            </button>
          </div>
        ) : (
          <div className={styles.toolbar}>
            <label className={styles.search}>
              <svg width="14" height="14" viewBox="0 0 16 16" fill="none" stroke="currentColor" strokeWidth="1.6" aria-hidden="true">
                <circle cx="7" cy="7" r="4.5" />
                <path d="M10.5 10.5L14 14" />
              </svg>
              <input value={q} onChange={(e) => setQ(e.target.value)} placeholder="Search text and channels" aria-label="Search posts" />
            </label>
            <FilterMenu label="Status" groups={statusGroups} values={statuses} onChange={setStatuses} />
            <FilterMenu label="Channels" groups={channelGroups} values={channels} onChange={setChannels} />
          </div>
        )}

        {(statuses.length > 0 || channels.length > 0) && !(canPost && selected.size > 0) && (
          <div className={styles.applied}>
            {statusChosen.length > 0 && (
              <span className={styles.chip}>
                Status is <b>{statusChosen.join(' or ')}</b>
                <button type="button" aria-label="Remove the status filter" onClick={() => setStatuses([])}>
                  <svg width="10" height="10" viewBox="0 0 10 10" stroke="currentColor" strokeWidth="1.6" aria-hidden="true">
                    <path d="M2 2l6 6M8 2l-6 6" />
                  </svg>
                </button>
              </span>
            )}
            {channelChosen.length > 0 && (
              <span className={styles.chip}>
                Channel is <b>{channelChosen.join(' or ')}</b>
                <button type="button" aria-label="Remove the channel filter" onClick={() => setChannels([])}>
                  <svg width="10" height="10" viewBox="0 0 10 10" stroke="currentColor" strokeWidth="1.6" aria-hidden="true">
                    <path d="M2 2l6 6M8 2l-6 6" />
                  </svg>
                </button>
              </span>
            )}
            <button type="button" className={styles.textBtn} onClick={clearAll}>
              Clear all
            </button>
          </div>
        )}

        <table className={styles.table}>
          <thead>
            <tr>
              {canPost && (
                <th className={styles.pick}>
                  <Checkbox
                    aria-label="Select all"
                    checked={allOn}
                    indeterminate={someOn}
                    onChange={() =>
                      setSelected((s) => {
                        const next = new Set(s);
                        rows.forEach((p) => (allOn ? next.delete(p.id) : next.add(p.id)));
                        return next;
                      })
                    }
                  />
                </th>
              )}
              <th>Post</th>
              <th className={styles.colChannels}>Channels</th>
              <th className={styles.colAuthor}>Created by</th>
              <th className={styles.colCreated}>Created at</th>
              <th className={styles.colScheduled}>Scheduled at</th>
              <th className={styles.colStatus}>Status</th>
              {canPost && (
                <th className={styles.actionsCol}>
                  <span className="sr-only">Actions</span>
                </th>
              )}
            </tr>
          </thead>
          <tbody>
            {rows.map((p) => {
              const line = secondLine(p);
              const media = p.mediaUrls[0];
              const author = p.createdBy;
              return (
                <tr key={p.id} className={selected.has(p.id) ? styles.rowOn : undefined} onClick={(e) => onRowClick(e, p)}>
                  {canPost && (
                    <td className={styles.pick}>
                      <Checkbox aria-label={`Select ${p.title}`} checked={selected.has(p.id)} onChange={() => toggle(p.id)} />
                    </td>
                  )}
                  <td className={styles.postCell}>
                    <span className={styles.post}>
                      {media ? (
                        <span className={`${styles.thumb} ${isVideoUrl(media) ? styles.thumbVideo : ''}`} style={{ backgroundImage: isVideoUrl(media) ? undefined : `url(${media})` }}>
                          {p.mediaUrls.length > 1 && <span className={styles.thumbCount}>{p.mediaUrls.length}</span>}
                        </span>
                      ) : (
                        <span className={styles.thumb} aria-hidden="true">
                          <svg width="16" height="16" viewBox="0 0 16 16" fill="none" stroke="currentColor" strokeWidth="1.4">
                            <path d="M3 4h10M3 8h10M3 12h6" />
                          </svg>
                        </span>
                      )}
                      <span className={styles.postText}>
                        <Link href={`/dashboard/posts/${p.id}`} className={styles.title}>
                          {p.title}
                        </Link>
                        <span className={line.problem ? styles.reason : styles.line}>{line.text}</span>
                      </span>
                    </span>
                  </td>
                  <td className={styles.colChannels}>
                    <Channels targets={p.targets} />
                  </td>
                  <td className={styles.colAuthor}>
                    {author ? (
                      <span className={styles.author} title={author.name}>
                        <Avatar size={24} initials={initials(author.name)} src={author.image ?? undefined} name={author.name} />
                        <span className={styles.authorName}>{author.name.split(/\s+/)[0]}</span>
                      </span>
                    ) : (
                      <span className={styles.muted}>Former member</span>
                    )}
                  </td>
                  <td className={styles.colCreated}>
                    <When iso={p.createdAt} />
                  </td>
                  <td className={styles.colScheduled}>{p.scheduledFor ?? p.publishedAt ? <When iso={(p.scheduledFor ?? p.publishedAt) as string} /> : <span className={styles.muted}>Not scheduled</span>}</td>
                  <td className={styles.colStatus}>
                    <PostStatus post={p} />
                  </td>
                  {canPost && (
                    <td className={styles.actionsCol}>
                      <Menu
                        items={menu(p)}
                        trigger={
                          <button type="button" className={styles.kebab} aria-label={`More actions for ${p.title}`}>
                            <svg width="14" height="14" viewBox="0 0 16 16" fill="currentColor" aria-hidden="true">
                              <circle cx="3" cy="8" r="1.4" />
                              <circle cx="8" cy="8" r="1.4" />
                              <circle cx="13" cy="8" r="1.4" />
                            </svg>
                          </button>
                        }
                      />
                    </td>
                  )}
                </tr>
              );
            })}
          </tbody>
        </table>

        {rows.length === 0 && (
          <div className={styles.empty}>
            {filtered ? (
              <>
                <b>No posts match</b>
                <span>
                  Try another search, or{' '}
                  <button type="button" className={styles.inlineBtn} onClick={clearAll}>
                    clear the filters
                  </button>
                  .
                </span>
              </>
            ) : (
              <>
                <b>No posts yet</b>
                <span>
                  {canPost ? (
                    <>
                      <Link href="/dashboard/posts/new">Write your first post</Link>. It publishes on its own at the time you pick.
                    </>
                  ) : (
                    'Nothing has been written in this workspace yet.'
                  )}
                </span>
              </>
            )}
          </div>
        )}

        {rows.length > 0 && (
          <div className={styles.foot}>
            {rows.length} of {posts.length} posts
          </div>
        )}
      </div>

      <Modal
        open={!!confirm}
        onClose={() => setConfirm(null)}
        title={confirm && confirm.length > 1 ? `Delete ${confirm.length} posts?` : 'Delete this post?'}
        description={
          confirm && confirm.some(isLocked)
            ? "This can't be undone. Published posts stay on the record and aren't deleted."
            : "This can't be undone."
        }
        footer={
          <>
            <Button variant="secondary" onClick={() => setConfirm(null)}>
              Cancel
            </Button>
            <Button
              variant="danger"
              loading={!!confirm && a.busy === confirm[0]?.id}
              onClick={async () => {
                if (!confirm) return;
                const removed = confirm.length === 1 ? await a.remove(confirm[0]) : await a.removeMany(confirm);
                if (removed) {
                  setConfirm(null);
                  setSelected(new Set());
                }
              }}
            >
              Delete
            </Button>
          </>
        }
      />
    </>
  );
}
