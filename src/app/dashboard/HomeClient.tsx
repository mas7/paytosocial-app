'use client';

import { useState } from 'react';

import Link from 'next/link';
import { useRouter } from 'next/navigation';

import { Badge, Button, Card, PlatformIcon, SetupChecklist, Skeleton, StatCard, useToast } from '@/components/ds';
import { PLATFORM_NAMES, type PlatformKey } from '@/components/sections/hero-plan/platforms';
import { apiBrowser } from '@/lib/api/browser';

import { useDashboard, type AccountHealth } from './DashboardContext';
import CalendarClient, { useMounted } from './calendar/CalendarClient';
import type { PostDto } from './calendar/dto';
import styles from './home.module.css';

export interface HomeAccount {
  id: string;
  platform: PlatformKey;
  handle: string;
  health: AccountHealth;
  scheduled: number;
}

interface Props {
  posts: PostDto[];
  accounts: HomeAccount[];
}

const Sparkle = (
  <svg width="11" height="11" viewBox="0 0 16 16" fill="currentColor" aria-hidden="true">
    <path d="M8 1l1.8 4.7L14.5 7.5l-4.7 1.8L8 14l-1.8-4.7L1.5 7.5l4.7-1.8z" />
  </svg>
);

function when(iso: string) {
  const d = new Date(iso);
  const today = new Date();
  const tomorrow = new Date(today.getFullYear(), today.getMonth(), today.getDate() + 1);
  const day = d.toDateString() === today.toDateString() ? 'Today' : d.toDateString() === tomorrow.toDateString() ? 'Tomorrow' : d.toLocaleDateString('en-US', { month: 'short', day: 'numeric' });
  return `${day} ${d.toLocaleTimeString('en-US', { hour: '2-digit', minute: '2-digit', hour12: false })}`;
}

export default function HomeClient({ posts, accounts }: Props) {
  const d = useDashboard();
  const router = useRouter();
  const toast = useToast();
  const [retrying, setRetrying] = useState<string | null>(null);
  const [today] = useState(() => new Date());
  const mounted = useMounted();

  const now = today.getTime();
  const weekEnd = now + 7 * 24 * 60 * 60 * 1000;
  const monthStart = new Date(today.getFullYear(), today.getMonth(), 1).getTime();
  const upcoming = posts
    .filter((p) => p.status === 'scheduled' || p.status === 'publishing')
    .sort((a, b) => a.when.localeCompare(b.when));
  const thisWeek = upcoming.filter((p) => p.status === 'scheduled' && Date.parse(p.when) >= now && Date.parse(p.when) < weekEnd);
  const publishedMonth = posts.filter((p) => p.status === 'published' && Date.parse(p.when) >= monthStart);
  const networks = new Set(publishedMonth.map((p) => p.platform)).size;
  const failed = posts.filter((p) => p.status === 'failed').sort((a, b) => b.when.localeCompare(a.when));
  const downAccounts = accounts.filter((a) => a.health === 'down');
  const attention = downAccounts.length + failed.length;

  /* ---- checklist ---- */
  const steps = [
    {
      key: 'connect',
      title: 'Connect a social account',
      sub: accounts.length ? `${accounts.length} connected` : 'X, LinkedIn, Instagram, TikTok and 5 more',
      done: accounts.length > 0,
      cta: 'Connect',
      href: '/dashboard/accounts',
    },
    {
      key: 'post',
      title: 'Create your first post',
      sub: 'Draft it, then schedule or publish now',
      done: posts.length > 0,
      cta: 'New post',
      href: '/dashboard/posts/new',
    },
  ];
  const counted = steps;
  const doneCount = counted.filter((s) => s.done).length;
  const showChecklist = d.canPost && doneCount < counted.length;

  const retry = async (id: string) => {
    if (!d.workspace) return;
    setRetrying(id);
    const ok = await apiBrowser
      .post(`/api/v1/workspaces/${d.workspace.id}/posts/${id}/publish`)
      .then(() => true, () => false);
    setRetrying(null);
    if (ok) {
      toast({ title: 'Publishing again', description: "We'll let you know when it's live.", tone: 'success' });
      router.refresh();
    } else toast({ title: "Couldn't publish", description: 'Check the account and try again.', tone: 'error' });
  };

  /* ---- assistant nudge ---- */
  const down = downAccounts[0];
  const ai = down
    ? {
        copy: `${PLATFORM_NAMES[down.platform]} is disconnected and ${down.scheduled} post${down.scheduled === 1 ? '' : 's'} depend on it. I can start the reconnect for you.`,
        cta: 'Fix it',
        act: () => router.push('/dashboard/accounts'),
      }
    : posts.length === 0
      ? {
          copy: "Tell me your networks and I'll connect them, then draft the first post.",
          cta: 'Start with a sentence',
          act: () => d.openAssistant(),
        }
      : { copy: 'Ask the assistant to draft, move or reschedule posts.', cta: 'Open assistant', act: () => d.openAssistant() };

  // Times are local to the browser; the server can't render them (hydration would mismatch).
  if (!mounted)
    return (
      <>
        <div className={styles.stats}>
          {[0, 1, 2, 3].map((i) => (
            <Skeleton key={i} height={110} radius={8} />
          ))}
        </div>
        <Skeleton height={520} radius={8} />
      </>
    );

  return (
    <>
      {showChecklist && (
        <SetupChecklist
          title="Get set up"
          description={<>Two steps and you&apos;re publishing. Your free trial covers everything, no card needed.</>}
          steps={steps.map((s, i) => ({
            key: s.key,
            title: s.title,
            description: s.sub,
            done: s.done,
            action:
              !s.done && s.cta ? (
                  <Button size="sm" variant={i === counted.findIndex((c) => !c.done) ? 'primary' : 'secondary'} href={s.href}>
                    {s.cta}
                  </Button>
                ) : undefined,
          }))}
        />
      )}

      <div className={styles.stats}>
        {d.canSeeBilling && d.subscribed ? (
          <StatCard
            label="Plan"
            value="$49/month"
            sub="Everything unlimited"
            badge={<Badge tone="success">Subscribed</Badge>}
            hover
            onClick={() => router.push('/dashboard/billing')}
          />
        ) : d.canSeeBilling ? (
          <StatCard
            label="Free trial"
            value={
              <>
                {d.trial.daysLeft}
                <span className={styles.muted}> day{d.trial.daysLeft === 1 ? '' : 's'} left</span>
              </>
            }
            sub="Then $49/month · everything unlimited"
            badge={<Badge tone={d.trial.active ? 'success' : 'warning'}>{d.trial.active ? 'Trial' : 'Ended'}</Badge>}
            hover
            onClick={() => router.push('/dashboard/billing')}
          />
        ) : (
          <StatCard label="Plan" value={<span className={styles.billedTo}>{d.billedTo ?? 'the owner'}</span>} sub="Covered by the workspace owner" />
        )}
        <StatCard
          label="Scheduled this week"
          value={thisWeek.length}
          sub={thisWeek[0] ? `Next: ${when(thisWeek[0].when)} · ${thisWeek[0].title}` : 'Nothing queued for the next 7 days'}
          hover
          onClick={() => router.push('/dashboard/calendar')}
        />
        <StatCard
          label="Published this month"
          value={publishedMonth.length}
          sub={`Across ${networks} network${networks === 1 ? '' : 's'}`}
          hover
          onClick={() => router.push('/dashboard/posts?status=published')}
        />
        <StatCard
          label="Connected accounts"
          value={accounts.length}
          sub={downAccounts.length ? `${downAccounts.length} need${downAccounts.length === 1 ? 's' : ''} reconnecting` : 'All connected'}
          hover
          onClick={() => router.push('/dashboard/accounts')}
        />
      </div>

      <div className={styles.grid}>
        <CalendarClient posts={posts} compact />

        <div className={styles.side}>
          <Card padded={false} className={styles.panel}>
            <div className={styles.panelHead}>
              <span className={styles.panelTitle}>Upcoming</span>
              <Link href="/dashboard/posts" className={styles.panelLink}>
                All posts
              </Link>
            </div>
            {upcoming.slice(0, 5).map((p) => (
              <Link key={p.id} href={`/dashboard/posts/${p.id}`} className={styles.row}>
                <PlatformIcon platform={p.platform} size={32} />
                <span className={styles.rowText}>
                  <span className={styles.rowTitle}>{p.title}</span>
                  <span className={styles.rowMeta}>
                    {when(p.when)} · {p.account}
                  </span>
                </span>
                {p.status === 'publishing' && (
                  <span className={`${styles.cost} ${styles.costPublishing}`}>publishing</span>
                )}
              </Link>
            ))}
            {upcoming.length === 0 && (
              <div className={styles.empty}>
                Nothing in the queue.
                {d.canPost && (
                  <>
                    <br />
                    <Link href="/dashboard/posts/new">Schedule something</Link> for this week.
                  </>
                )}
              </div>
            )}
          </Card>

          {attention > 0 && (
            <Card padded={false} className={`${styles.panel} ${styles.panelDanger}`}>
              <div className={`${styles.panelHead} ${styles.panelHeadDanger}`}>
                <span className={styles.panelTitle}>Needs attention</span>
                <span className={styles.count}>
                  {attention} item{attention === 1 ? '' : 's'}
                </span>
              </div>
              {downAccounts.map((a) => (
                <div key={a.id} className={styles.issue}>
                  <div className={styles.issueMain}>
                    <PlatformIcon platform={a.platform} size={32} dim />
                    <span className={styles.rowText}>
                      <span className={styles.rowTitle}>
                        {PLATFORM_NAMES[a.platform]} {a.handle} disconnected
                      </span>
                      <span className={styles.issueReason}>
                        {a.scheduled} scheduled post{a.scheduled === 1 ? '' : 's'} will fail
                      </span>
                    </span>
                  </div>
                  {d.canPost && (
                    <div className={styles.issueActions}>
                      <Button size="sm" href="/dashboard/accounts">
                        Reconnect
                      </Button>
                    </div>
                  )}
                </div>
              ))}
              {failed.map((p) => (
                <div key={p.id} className={styles.issue}>
                  <div className={styles.issueMain}>
                    <PlatformIcon platform={p.platform} size={32} />
                    <span className={styles.rowText}>
                      <span className={styles.rowTitle}>{p.title}</span>
                      <span className={styles.issueReason}>
                        Failed {new Date(p.when).toLocaleDateString('en-US', { month: 'short', day: 'numeric' })}
                        {p.error ? ` · ${p.error}` : ''}
                      </span>
                    </span>
                  </div>
                  {d.canPost && (
                    <div className={styles.issueActions}>
                      <Button size="sm" loading={retrying === p.id} onClick={() => retry(p.id)}>
                        Retry
                      </Button>
                      <Button size="sm" variant="secondary" href={`/dashboard/posts/${p.id}`}>
                        View post
                      </Button>
                    </div>
                  )}
                </div>
              ))}
            </Card>
          )}

          <Card className={styles.ai}>
            <div className={styles.aiHead}>
              <span className={styles.aiIcon}>{Sparkle}</span>
              <span>Assistant</span>
            </div>
            <div className={styles.aiCopy}>{ai.copy}</div>
            {d.canPost && (
              <div className={styles.aiActions}>
                <Button size="sm" onClick={ai.act}>
                  {ai.cta}
                </Button>
                <Button size="sm" variant="secondary" onClick={() => d.openAssistant()}>
                  Ask something else
                </Button>
              </div>
            )}
          </Card>
        </div>
      </div>
    </>
  );
}
