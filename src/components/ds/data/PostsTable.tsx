'use client';

import { useMemo, useState } from 'react';

import StatusChip, { type PostStatus } from '@/components/ds/StatusChip';
import { PLATFORM_NAMES, type PlatformKey } from '@/components/sections/hero-plan/platforms';

import DataTable, { type Column } from './DataTable';
import MiniSelect from './MiniSelect';
import PlatformIcon from './PlatformIcon';
import styles from './data.module.css';

interface Post {
  id: string;
  date: string;
  ts: number;
  platform: PlatformKey;
  title: string;
  account: string;
  status: PostStatus;
  updated: string;
  error?: string;
  body: string;
  timeline: { text: string; at: string; dot: string }[];
}

const D = (m: number, d: number, h: number, mi = 0) => new Date(2026, m - 1, d, h, mi).getTime();
const fmt = (ts: number) => {
  const d = new Date(ts);
  return `${d.toLocaleString('en', { month: 'short' })} ${d.getDate()}, ${String(d.getHours()).padStart(2, '0')}:${String(d.getMinutes()).padStart(2, '0')}`;
};
const mk = (
  p: Omit<Post, 'date' | 'body' | 'timeline'> & Partial<Pick<Post, 'body' | 'timeline'>>
): Post => ({
  date: fmt(p.ts),
  body: `${p.title} — full post body goes here. Links, hashtags and media are attached in the composer.`,
  timeline: [
    { text: 'Created', at: fmt(p.ts - 36e5 * 30), dot: '#94A3B8' },
    {
      text: `Scheduled for ${PLATFORM_NAMES[p.platform]}`,
      at: fmt(p.ts - 36e5 * 24),
      dot: '#1D4ED8',
    },
    p.status === 'published'
      ? { text: 'Published', at: fmt(p.ts), dot: '#15803D' }
      : p.status === 'failed'
        ? { text: p.error ?? 'Failed', at: fmt(p.ts), dot: '#DC2626' }
        : { text: 'Waiting', at: '—', dot: '#F59E0B' },
  ],
  ...p,
});

export const POSTS: Post[] = [
  mk({
    id: '1',
    ts: D(9, 12, 9),
    platform: 'x',
    title: 'Launch thread: three lessons from Q3',
    account: '@acme',
    status: 'scheduled',
    updated: '2h ago',
  }),
  mk({
    id: '2',
    ts: D(9, 12, 14, 30),
    platform: 'li',
    title: "We're hiring a designer",
    account: 'Acme Studio',
    status: 'scheduled',
    updated: '5h ago',
  }),
  mk({
    id: '3',
    ts: D(9, 10, 11),
    platform: 'ig',
    title: 'Behind the scenes: studio tour reel',
    account: '@acme.studio',
    status: 'published',
    updated: 'Sep 10',
  }),
  mk({
    id: '4',
    ts: D(9, 9, 17),
    platform: 'tt',
    title: 'Product teaser (15s)',
    account: '@acme',
    status: 'failed',
    updated: 'Sep 9',
    error: 'TikTok rejected the media: video longer than 10 minutes.',
  }),
  mk({
    id: '5',
    ts: D(9, 9, 9),
    platform: 'yt',
    title: 'Changelog walkthrough v2.4',
    account: 'Acme',
    status: 'published',
    updated: 'Sep 9',
  }),
  mk({
    id: '6',
    ts: D(9, 8, 8),
    platform: 'fb',
    title: 'Customer story: Northwind',
    account: 'Acme Studio',
    status: 'published',
    updated: 'Sep 8',
  }),
  mk({
    id: '7',
    ts: D(9, 13, 10),
    platform: 'th',
    title: 'Quick take on the new API',
    account: '@acme',
    status: 'draft',
    updated: '1d ago',
  }),
  mk({
    id: '8',
    ts: D(9, 7, 12),
    platform: 'pi',
    title: 'Moodboard: autumn palette',
    account: 'acme.studio',
    status: 'published',
    updated: 'Sep 7',
  }),
  mk({
    id: '9',
    ts: D(9, 6, 18),
    platform: 'li',
    title: 'Why we moved to one flat plan',
    account: 'Acme Studio',
    status: 'failed',
    updated: 'Sep 6',
    error: 'LinkedIn token expired.',
  }),
  mk({
    id: '10',
    ts: D(9, 5, 9),
    platform: 'x',
    title: 'Weekly metrics recap',
    account: '@acme',
    status: 'published',
    updated: 'Sep 5',
  }),
  mk({
    id: '11',
    ts: D(9, 12, 12),
    platform: 'sc',
    title: 'Story: office dog day',
    account: 'acme',
    status: 'publishing',
    updated: 'just now',
  }),
  mk({
    id: '12',
    ts: D(9, 4, 15),
    platform: 'ig',
    title: 'Carousel: 5 scheduling tips',
    account: '@acme.studio',
    status: 'published',
    updated: 'Sep 4',
  }),
];

const STATUSES: { value: string; label: string }[] = [
  { value: '', label: 'All statuses' },
  ...(['draft', 'scheduled', 'publishing', 'published', 'failed'] as PostStatus[]).map((s) => ({
    value: s,
    label: s[0].toUpperCase() + s.slice(1),
  })),
];
const PLATFORMS = [
  { value: '', label: 'All platforms' },
  ...(Object.keys(PLATFORM_NAMES) as PlatformKey[]).map((k) => ({
    value: k,
    label: PLATFORM_NAMES[k],
  })),
];

const COLUMNS: Column<Post>[] = [
  {
    key: 'date',
    label: 'Date',
    width: '110px',
    sortValue: (r) => r.ts,
    render: (r) => <span className={styles.date}>{r.date}</span>,
  },
  {
    key: 'post',
    label: 'Post',
    width: 'minmax(220px, 2fr)',
    sortValue: (r) => r.title,
    render: (r) => (
      <span className={styles.postCell}>
        <PlatformIcon platform={r.platform} size={24} />
        <span className={styles.postText}>
          <span style={{ fontWeight: 500 }}>{r.title}</span>
          <span className={styles.meta}>{r.account}</span>
        </span>
      </span>
    ),
  },
  {
    key: 'status',
    label: 'Status',
    width: '130px',
    optional: true,
    sortValue: (r) => r.status,
    render: (r) => (
      <StatusChip status={r.status} title={r.error}>
        {r.status === 'failed' ? 'Failed' : undefined}
      </StatusChip>
    ),
  },
  {
    key: 'updated',
    label: 'Updated',
    width: '90px',
    optional: true,
    render: (r) => <span className={styles.meta}>{r.updated}</span>,
  },
];

/** Artboard example: the posts table with search, status/platform filters, bulk actions and the expanded timeline. */
export default function PostsTable() {
  const [q, setQ] = useState('');
  const [status, setStatus] = useState('');
  const [platform, setPlatform] = useState('');
  const hasFilters = q || status || platform;
  const clear = () => (setQ(''), setStatus(''), setPlatform(''));

  const rows = useMemo(() => {
    const needle = q.trim().toLowerCase();
    return POSTS.filter(
      (p) =>
        (!needle || `${p.title} ${p.account}`.toLowerCase().includes(needle)) &&
        (!status || p.status === status) &&
        (!platform || p.platform === platform)
    );
  }, [q, status, platform]);

  return (
    <DataTable
      columns={COLUMNS}
      rows={rows}
      rowKey={(r) => r.id}
      selectable
      total={212}
      itemLabel="posts"
      pageSize={10}
      initialSort={{ key: 'date', dir: 'desc' }}
      onExport={() => {}}
      bulkActions={[
        { label: 'Reschedule', onClick: () => {} },
        { label: 'Duplicate', onClick: () => {} },
        { label: 'Delete', tone: 'danger', onClick: () => {} },
      ]}
      emptyTitle="No posts match"
      emptyBody={
        <>
          Try a different search or{' '}
          <a href="#" className={styles.link} onClick={(e) => (e.preventDefault(), clear())}>
            clear the filters
          </a>
          .
        </>
      }
      toolbar={
        <>
          <label className={styles.search}>
            <svg
              width="14"
              height="14"
              viewBox="0 0 16 16"
              fill="none"
              stroke="currentColor"
              strokeWidth="1.6"
              aria-hidden="true"
            >
              <circle cx="7" cy="7" r="4.5" />
              <path d="M10.5 10.5L14 14" />
            </svg>
            <input
              value={q}
              onChange={(e) => setQ(e.target.value)}
              placeholder="Search posts…"
              aria-label="Search posts"
            />
          </label>
          <MiniSelect
            label="Status"
            width={170}
            options={STATUSES}
            value={status}
            onChange={setStatus}
          />
          <MiniSelect
            label="Platform"
            width={190}
            options={PLATFORMS}
            value={platform}
            onChange={setPlatform}
          />
          {hasFilters && (
            <a href="#" className={styles.link} onClick={(e) => (e.preventDefault(), clear())}>
              Clear filters
            </a>
          )}
        </>
      }
      menu={(r) => [
        { label: 'View post' },
        { label: 'Edit' },
        { label: 'Reschedule', shortcut: 'R' },
        ...(r.status === 'failed' ? [{ label: 'Retry now', tone: 'brand' as const }] : []),
        'divider',
        { label: 'Delete', tone: 'danger' },
      ]}
      expand={(r) => (
        <div className={styles.detail}>
          <div className={styles.detailCol}>
            <div className={styles.detailHead}>Timeline</div>
            {r.timeline.map((t) => (
              <div key={t.text} className={styles.tl}>
                <span className={styles.tlDot} style={{ background: t.dot }} />
                <span>{t.text}</span>
                <span className={styles.tlAt}>{t.at}</span>
              </div>
            ))}
          </div>
          <div className={styles.detailCol}>
            <div className={styles.detailHead}>Content</div>
            <div className={styles.body}>{r.body}</div>
            <div style={{ display: 'flex', gap: 8 }}>
              <button type="button" className={styles.smBtn}>
                Open
              </button>
              {r.status === 'failed' && (
                <button type="button" className={`${styles.smBtn} ${styles.smPrimary}`}>
                  Retry
                </button>
              )}
            </div>
          </div>
        </div>
      )}
    />
  );
}
