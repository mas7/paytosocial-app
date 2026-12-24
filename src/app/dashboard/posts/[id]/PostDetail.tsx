'use client';

import { type ComponentType, useState } from 'react';

import Link from 'next/link';
import { useRouter } from 'next/navigation';

import { useDashboard } from '@/app/dashboard/DashboardContext';
import { useMounted } from '@/app/dashboard/calendar/CalendarClient';
import { settingsFromTarget } from '@/app/dashboard/posts/new/composer-data';
import { PostStatus } from '@/app/dashboard/posts/PostsTable';
import { usePostActions } from '@/components/dashboard/usePostActions';
import { inFlight, useRefreshWhilePublishing } from '@/components/dashboard/useRefreshWhilePublishing';
import { Avatar, Button, Menu, type MenuItem, Modal, PlatformIcon, useToast } from '@/components/ds';
import {
  FacebookPreview,
  InstagramPreview,
  LinkedInPreview,
  PinterestPreview,
  type PreviewProps,
  SnapchatPreview,
  ThreadsPreview,
  TikTokPreview,
  XPreview,
  YouTubePreview,
} from '@/components/ds/composer/previews';
import { DEFAULT_SETTINGS, PLATFORM_LIMITS } from '@/components/ds/composer/types';
import { PLATFORM_NAMES, type PlatformKey } from '@/components/sections/hero-plan/platforms';
import { type PostRowDto, type PostTargetDto, fmtDay, fmtTime, isLocked, isVideoUrl } from '@/lib/post-row';

import styles from './postDetail.module.css';

/** The composer's own preview for each network, so a post looks the same written and sent. */
const PREVIEWS: Record<PlatformKey, ComponentType<PreviewProps>> = {
  fb: FacebookPreview,
  ig: InstagramPreview,
  x: XPreview,
  li: LinkedInPreview,
  tt: TikTokPreview,
  yt: YouTubePreview,
  th: ThreadsPreview,
  pi: PinterestPreview,
  sc: SnapchatPreview,
};

const initials = (name: string) =>
  name
    .replace(/^@/, '')
    .split(/[\s.]+/)
    .filter(Boolean)
    .slice(0, 2)
    .map((w) => w[0]?.toUpperCase())
    .join('');

const list = (names: string[]) => {
  const unique = [...new Set(names)];
  return unique.length < 3 ? unique.join(' and ') : `${unique.slice(0, -1).join(', ')} and ${unique.at(-1)}`;
};

/** "Thu 15 Oct, 10:15 AM", after mount (it depends on the browser's clock and time zone). */
function At({ iso }: { iso: string }) {
  const mounted = useMounted();
  return mounted ? (
    <>
      {fmtDay(iso)}, {fmtTime(iso)}
    </>
  ) : null;
}

type TargetState = 'published' | 'failed' | 'review' | 'publishing' | 'processing' | 'scheduled' | 'draft';

function targetState(p: PostRowDto, t: PostTargetDto): TargetState {
  if (t.status === 'published' || t.status === 'failed') return t.status;
  if (t.status === 'reconciliation_required') return 'review';
  if (t.status === 'processing') return 'processing';
  if (t.status === 'publishing') return 'publishing';
  return p.status === 'draft' ? 'draft' : 'scheduled';
}

const STATE_LABEL: Record<TargetState, string> = {
  published: 'Published',
  failed: 'Failed',
  review: 'Needs review',
  publishing: 'Publishing',
  processing: 'Processing',
  scheduled: 'Scheduled',
  draft: 'Draft',
};

interface HistoryItem {
  at: string;
  tone: 'muted' | 'brand' | 'success' | 'danger';
  text: React.ReactNode;
}

/** What happened to the post, oldest first, from what the post records. */
function history(p: PostRowDto): HistoryItem[] {
  const items: HistoryItem[] = [
    {
      at: p.createdAt,
      tone: 'muted',
      text: p.createdBy ? (
        <>
          <b>{p.createdBy.name.split(/\s+/)[0]}</b> created the post
        </>
      ) : (
        'Post created'
      ),
    },
  ];
  if (p.scheduledFor && p.status !== 'draft')
    items.push({ at: p.scheduledFor, tone: 'brand', text: `Scheduled for ${list(p.targets.map((t) => PLATFORM_NAMES[t.platform]))}` });
  for (const t of p.targets) {
    if (t.status === 'published' && t.publishedAt)
      items.push({ at: t.publishedAt, tone: 'success', text: <>Published on <b>{PLATFORM_NAMES[t.platform]}</b></> });
    if (t.status === 'failed') items.push({ at: p.updatedAt, tone: 'danger', text: <>Failed on <b>{PLATFORM_NAMES[t.platform]}</b></> });
    if (t.status === 'reconciliation_required')
      items.push({ at: p.updatedAt, tone: 'danger', text: <><b>{PLATFORM_NAMES[t.platform]}</b> didn’t confirm it went live</> });
  }
  return items.sort((a, b) => Date.parse(a.at) - Date.parse(b.at));
}

export default function PostDetail({ post: p }: { post: PostRowDto }) {
  const { canPost } = useDashboard();
  const router = useRouter();
  const toast = useToast();
  const a = usePostActions();
  const [sel, setSel] = useState(0);
  const [confirm, setConfirm] = useState(false);
  useRefreshWhilePublishing(inFlight([p]));

  const heading = p.body.split('\n').find((l) => l.trim())?.trim() || p.title;
  const many = p.targets.length > 1;
  const shown = p.targets[Math.min(sel, p.targets.length - 1)];
  const failed = p.targets.filter((t) => t.status === 'failed');
  const live = p.targets.filter((t) => t.status === 'published' && t.url);
  const editUrl = `/dashboard/posts/new?edit=${p.id}`;

  // The one thing this post needs next is a button; everything else is in the menu.
  const primary: { label: string; run: () => void } | null = failed.length
    ? {
        label: failed.length === p.targets.length ? 'Retry' : failed.length === 1 ? `Retry ${PLATFORM_NAMES[failed[0].platform]}` : `Retry ${failed.length} failed`,
        run: () => void a.retry(p, failed),
      }
    : p.status === 'draft'
      ? { label: 'Schedule…', run: () => router.push(editUrl) }
      : p.status === 'scheduled'
        ? { label: 'Edit', run: () => router.push(editUrl) }
        : null;

  const menu: MenuItem[] = [
    ...(p.status === 'draft' ? [{ label: 'Edit', onSelect: () => router.push(editUrl) }] : []),
    ...(p.status === 'scheduled' ? [{ label: 'Move to tomorrow', onSelect: () => void a.move(p, 1) }] : []),
    'separator' as const,
    ...live.map((t) => ({
      label: `View on ${PLATFORM_NAMES[t.platform]}`,
      icon: (
        <span aria-hidden="true">
          <PlatformIcon platform={t.platform} size={20} round />
        </span>
      ),
      onSelect: () => window.open(t.url as string, '_blank', 'noopener,noreferrer'),
    })),
    'separator' as const,
    { label: 'Duplicate', onSelect: () => void a.duplicate(p) },
    {
      label: 'Copy link',
      onSelect: () =>
        void navigator.clipboard?.writeText(window.location.href).then(
          () => toast({ tone: 'success', title: 'Link copied' }),
          () => toast({ tone: 'error', title: "Couldn't copy the link" })
        ),
    },
    ...(!isLocked(p) ? ['separator' as const, { label: 'Delete', destructive: true, onSelect: () => setConfirm(true) }] : []),
  ].filter((it, i, all) => it !== 'separator' || (i > 0 && all[i - 1] !== 'separator' && i < all.length - 1));

  const Preview = PREVIEWS[shown.platform];
  const media = p.mediaUrls.map((url, i) => ({ id: `m${i}`, url, video: isVideoUrl(url) }));
  const when = p.publishedAt ?? p.scheduledFor;
  const videos = media.filter((m) => m.video).length;
  const mediaNote = media.length
    ? videos === media.length
      ? `${videos} ${videos === 1 ? 'video' : 'videos'}`
      : `${media.length} ${media.length === 1 ? 'image' : 'images'}`
    : 'Text only';

  return (
    <div>
      <Link href="/dashboard/posts" className={styles.back}>
        <svg width="16" height="16" viewBox="0 0 16 16" fill="none" stroke="currentColor" strokeWidth="1.6" aria-hidden="true">
          <path d="M10 3L5 8l5 5" />
        </svg>
        Posts
      </Link>

      <div className={styles.titleRow}>
        <h1 className={styles.title}>{heading}</h1>
        {canPost && (
          <div className={styles.actions}>
            {primary && (
              <Button loading={a.busy === p.id} onClick={primary.run}>
                {primary.label}
              </Button>
            )}
            <Menu
              items={menu}
              trigger={
                <button type="button" className={styles.more} aria-label="More actions">
                  <svg width="16" height="16" viewBox="0 0 16 16" fill="currentColor" aria-hidden="true">
                    <circle cx="3" cy="8" r="1.4" />
                    <circle cx="8" cy="8" r="1.4" />
                    <circle cx="13" cy="8" r="1.4" />
                  </svg>
                </button>
              }
            />
          </div>
        )}
      </div>

      <dl className={styles.facts}>
        <div>
          <dt>Status</dt>
          <dd>
            <PostStatus post={p} />
          </dd>
        </div>
        <div>
          <dt>Created by</dt>
          <dd>
            {p.createdBy ? (
              <>
                <Avatar size={24} initials={initials(p.createdBy.name)} src={p.createdBy.image ?? undefined} name={p.createdBy.name} />
                {p.createdBy.name}
              </>
            ) : (
              <span className={styles.muted}>Former member</span>
            )}
          </dd>
        </div>
        <div>
          <dt>Created at</dt>
          <dd>
            <At iso={p.createdAt} />
          </dd>
        </div>
        <div>
          <dt>Scheduled at</dt>
          <dd>{p.scheduledFor ? <At iso={p.scheduledFor} /> : <span className={styles.muted}>Not scheduled</span>}</dd>
        </div>
      </dl>

      <div className={styles.cols}>
        <section className={styles.card} aria-label="Preview">
          <div className={styles.cardHead}>
            <h2>Preview</h2>
            {many && (
              <div className={styles.stepper}>
                <button type="button" className={styles.step} aria-label="Previous channel" disabled={sel === 0} onClick={() => setSel((s) => s - 1)}>
                  <svg width="14" height="14" viewBox="0 0 16 16" fill="none" stroke="currentColor" strokeWidth="1.7" aria-hidden="true">
                    <path d="M10 3L5 8l5 5" />
                  </svg>
                </button>
                <span className={styles.pos}>
                  {sel + 1} of {p.targets.length}
                </span>
                <button
                  type="button"
                  className={styles.step}
                  aria-label="Next channel"
                  disabled={sel === p.targets.length - 1}
                  onClick={() => setSel((s) => s + 1)}
                >
                  <svg width="14" height="14" viewBox="0 0 16 16" fill="none" stroke="currentColor" strokeWidth="1.7" aria-hidden="true">
                    <path d="M6 3l5 5-5 5" />
                  </svg>
                </button>
              </div>
            )}
          </div>
          <div className={styles.stage}>
            <div className={styles.previewFrame}>
              <Preview
                text={p.body}
                media={media}
                account={{
                  initials: initials(shown.accountName),
                  handle: shown.username ? `@${shown.username}` : shown.accountHandle,
                  displayName: shown.accountName.replace(/^@/, ''),
                  sub: shown.organization ? 'Company page' : '',
                  organization: shown.organization,
                }}
                date={when ? new Date(when) : null}
                settings={{ ...DEFAULT_SETTINGS, ...(settingsFromTarget(shown.platform, shown.settings) ?? {}) }}
              />
            </div>
          </div>
          <div className={styles.cardFoot}>
            <span>
              {mediaNote} · {p.body.length.toLocaleString('en-US')} of {PLATFORM_LIMITS[shown.platform].toLocaleString('en-US')} characters
            </span>
            {shown.status === 'published' && shown.url && (
              <a href={shown.url} target="_blank" rel="noreferrer">
                Open on {PLATFORM_NAMES[shown.platform]} ↗
              </a>
            )}
          </div>
        </section>

        <div className={styles.side}>
          <section className={styles.card} aria-label="Channels">
            <div className={styles.cardHead}>
              <h2>Channels</h2>
              <span className={styles.count}>{p.targets.length}</span>
              {many && <span className={styles.hint}>Pick one to preview it</span>}
            </div>
            <ul className={styles.channels}>
              {p.targets.map((t, i) => {
                const state = targetState(p, t);
                const on = many && i === sel;
                return (
                  <li key={t.id} className={`${styles.channel} ${on ? styles.channelOn : ''}`}>
                    {many && (
                      <button
                        type="button"
                        className={styles.pick}
                        aria-pressed={on}
                        aria-label={`Preview on ${PLATFORM_NAMES[t.platform]}, ${t.accountName}`}
                        onClick={() => setSel(i)}
                      />
                    )}
                    <PlatformIcon platform={t.platform} size={32} round />
                    <div className={styles.channelText}>
                      <div className={styles.channelTop}>
                        <span className={styles.channelName}>{t.accountName}</span>
                        <span className={`${styles.state} ${styles[`state_${state}`]}`}>{STATE_LABEL[state]}</span>
                      </div>
                      <div className={styles.channelSub}>
                        {PLATFORM_NAMES[t.platform]}
                        {' · '}
                        {state === 'published' && t.publishedAt ? (
                          <At iso={t.publishedAt} />
                        ) : state === 'failed' || state === 'review' ? (
                          <>
                            Tried <At iso={p.updatedAt} />
                          </>
                        ) : p.scheduledFor ? (
                          <At iso={p.scheduledFor} />
                        ) : (
                          'No time set'
                        )}
                        {t.url && state === 'published' && (
                          <>
                            {' · '}
                            <a href={t.url} target="_blank" rel="noreferrer" className={styles.above} aria-label={`View on ${PLATFORM_NAMES[t.platform]}`}>
                              View ↗
                            </a>
                          </>
                        )}
                      </div>
                      {(state === 'failed' || state === 'review') && t.errorMessage && <p className={styles.reason}>{t.errorMessage}</p>}
                      {(state === 'publishing' || state === 'processing') && (
                        <p className={styles.progress} role="status">
                          {state === 'processing'
                            ? `${PLATFORM_NAMES[t.platform]} is still processing the post. This page updates on its own.`
                            : `Sending to ${PLATFORM_NAMES[t.platform]}. This page updates on its own.`}
                        </p>
                      )}
                      {canPost && state === 'failed' && failed.length > 1 && (
                        <div className={`${styles.channelActions} ${styles.above}`}>
                          <Button size="sm" variant="secondary" loading={a.busy === p.id} onClick={() => void a.retry(p, [t])}>
                            Retry {PLATFORM_NAMES[t.platform]}
                          </Button>
                        </div>
                      )}
                      {canPost && state === 'review' && (
                        <div className={`${styles.channelActions} ${styles.above}`}>
                          <span className={styles.muted}>Check the account, then:</span>
                          <Button size="sm" variant="secondary" loading={a.busy === p.id} onClick={() => void a.resolve(p, t, 'published')}>
                            It went live
                          </Button>
                          <Button size="sm" variant="ghost" loading={a.busy === p.id} onClick={() => void a.resolve(p, t, 'not_published')}>
                            It didn&apos;t
                          </Button>
                        </div>
                      )}
                    </div>
                  </li>
                );
              })}
            </ul>
          </section>

          <section className={styles.card} aria-label="History">
            <div className={styles.cardHead}>
              <h2>History</h2>
            </div>
            <ol className={styles.history}>
              {history(p).map((h, i) => (
                <li key={i}>
                  <span className={`${styles.dot} ${styles[`dot_${h.tone}`]}`} aria-hidden="true" />
                  <div>
                    <div className={styles.historyText}>{h.text}</div>
                    <div className={styles.historyTime}>
                      <At iso={h.at} />
                    </div>
                  </div>
                </li>
              ))}
            </ol>
          </section>
        </div>
      </div>

      <Modal
        open={confirm}
        onClose={() => setConfirm(false)}
        title="Delete this post?"
        description="This can't be undone."
        footer={
          <>
            <Button variant="secondary" onClick={() => setConfirm(false)}>
              Cancel
            </Button>
            <Button
              variant="danger"
              loading={a.busy === p.id}
              onClick={async () => {
                if (await a.remove(p)) {
                  setConfirm(false);
                  router.push('/dashboard/posts');
                }
              }}
            >
              Delete
            </Button>
          </>
        }
      />
    </div>
  );
}
