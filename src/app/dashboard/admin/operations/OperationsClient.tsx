'use client';

import { useState } from 'react';

import { useRouter } from 'next/navigation';

import { useMounted } from '@/app/dashboard/calendar/CalendarClient';
import { Button, Card, HealthStrip, InlineAlert, Skeleton, useToast } from '@/components/ds';
import type { HealthItem } from '@/components/ds';
import { apiBrowser } from '@/lib/api/browser';
import { ApiError } from '@/lib/api/errors';

import styles from './operations.module.css';

/** `GET /api/v1/admin/operations/health`. */
export interface SystemHealth {
  status: 'ok' | 'degraded';
  checks: {
    database: { ok: boolean };
    cache: { ok: boolean };
    horizon: { status: string };
    scheduler: { ok: boolean; last_run_at: string | null };
    queues: Record<string, { size: number | null }>;
    failed_jobs: { count: number };
  };
}

/** `GET /api/v1/admin/operations/failed-jobs`: errors are already redacted; payloads are never sent. */
export interface FailedJob {
  uuid: string;
  job: string | null;
  connection: string;
  queue: string;
  error: string;
  failed_at: string;
}

const TASKS = [
  { value: 'dispatch-due-posts', label: 'Publish due posts', sub: 'Queue scheduled posts whose time has come.' },
  { value: 'flag-stalled-targets', label: 'Flag stalled posts', sub: 'Move deliveries stuck in publishing to review.' },
  { value: 'dispatch-token-refreshes', label: 'Refresh expiring tokens', sub: 'Queue token refreshes for accounts about to expire.' },
  { value: 'send-trial-reminders', label: 'Send trial reminders', sub: 'Email owners whose trial ends soon or has ended.' },
];

const shortName = (job: string | null) => (job ? (job.split('\\').at(-1) ?? job) : 'Unknown job');
const reason = (e: unknown) => (e instanceof ApiError && e.status !== 0 ? e.message : "Couldn't reach the API. Try again.");
const when = (iso: string) =>
  new Date(iso).toLocaleString('en-US', { month: 'short', day: 'numeric', hour: '2-digit', minute: '2-digit', hour12: false });

function healthItems({ checks }: SystemHealth): HealthItem[] {
  return [
    { label: 'Database', status: checks.database.ok ? 'ok' : 'down' },
    { label: 'Cache', status: checks.cache.ok ? 'ok' : 'down' },
    { label: 'Horizon', status: checks.horizon.status === 'running' ? 'ok' : 'down', note: checks.horizon.status },
    {
      label: 'Scheduler',
      status: checks.scheduler.ok ? 'ok' : 'down',
      note: checks.scheduler.last_run_at ? `last run ${when(checks.scheduler.last_run_at)}` : 'no heartbeat',
    },
    {
      label: 'Failed jobs',
      status: checks.failed_jobs.count ? 'warn' : 'ok',
      note: String(checks.failed_jobs.count),
    },
  ];
}

/** Staff-only operations: system health, queue backlog, failed jobs (retry) and the scheduled tasks (run now). */
export default function OperationsClient({ health, failedJobs, canRun }: { health: SystemHealth; failedJobs: FailedJob[]; canRun: boolean }) {
  const router = useRouter();
  const toast = useToast();
  const [busy, setBusy] = useState<string | null>(null);
  const [lastRun, setLastRun] = useState<{ task: string; exit_code: number; output: string } | null>(null);
  // Times render in the browser's zone, which the server can't know.
  const mounted = useMounted();

  const retry = async (job: FailedJob) => {
    setBusy(job.uuid);
    try {
      await apiBrowser.post(`/api/v1/admin/operations/failed-jobs/${job.uuid}/retry`);
      toast({ title: 'Job queued again', description: shortName(job.job), tone: 'success' });
      router.refresh();
    } catch (e) {
      toast({ title: "Couldn't retry the job", description: reason(e), tone: 'error' });
    } finally {
      setBusy(null);
    }
  };

  const run = async (task: string) => {
    setBusy(task);
    try {
      const { data } = await apiBrowser.post<{ data: { task: string; exit_code: number; output: string } }>(`/api/v1/admin/operations/tasks/${task}/run`);
      setLastRun(data);
      router.refresh();
    } catch (e) {
      toast({ title: "Couldn't run the task", description: reason(e), tone: 'error' });
    } finally {
      setBusy(null);
    }
  };

  if (!mounted) return <Skeleton height={480} radius={8} />;

  return (
    <div className={styles.stack}>
      {health.status === 'degraded' && (
        <InlineAlert tone="danger">
          <b>System degraded.</b> A check below is failing; publishing may be delayed until it recovers.
        </InlineAlert>
      )}
      {!canRun && <InlineAlert tone="info">You can view operations but not run them.</InlineAlert>}

      <HealthStrip items={healthItems(health)} />

      <div className={styles.grid}>
        <Card className={styles.card}>
          <div className={styles.title}>Queues</div>
          <ul className={styles.list}>
            {Object.entries(health.checks.queues).map(([name, { size }]) => (
              <li key={name} className={styles.row}>
                <code>{name}</code>
                <span className={styles.mono}>{size === null ? 'unknown' : `${size} waiting`}</span>
              </li>
            ))}
          </ul>
        </Card>

        <Card className={styles.card}>
          <div className={styles.title}>Scheduled tasks</div>
          <ul className={styles.list}>
            {TASKS.map((t) => (
              <li key={t.value} className={styles.row}>
                <span className={styles.text}>
                  <b>{t.label}</b>
                  <span className={styles.sub}>{t.sub}</span>
                </span>
                {canRun && (
                  <Button size="sm" variant="secondary" aria-label={`Run ${t.label}`} loading={busy === t.value} disabled={busy !== null} onClick={() => void run(t.value)}>
                    Run now
                  </Button>
                )}
              </li>
            ))}
          </ul>
          {lastRun && (
            <section className={styles.output} aria-label="Last run">
              <div className={styles.sub}>
                {lastRun.task} · exit {lastRun.exit_code}
              </div>
              <pre>{lastRun.output || '(no output)'}</pre>
            </section>
          )}
        </Card>
      </div>

      <Card className={styles.card}>
        <div className={styles.title}>Failed jobs · latest 50</div>
        {failedJobs.length === 0 ? (
          <div className={styles.sub}>No failed jobs.</div>
        ) : (
          <ul className={styles.list}>
            {failedJobs.map((job) => (
              <li key={job.uuid} className={styles.row}>
                <span className={styles.text}>
                  <b>{shortName(job.job)}</b>
                  <span className={styles.sub}>
                    {job.queue} · {when(job.failed_at.replace(' ', 'T') + 'Z')}
                  </span>
                  <span className={styles.error}>{job.error}</span>
                </span>
                {canRun && (
                  <Button size="sm" variant="secondary" aria-label={`Retry ${shortName(job.job)}`} loading={busy === job.uuid} disabled={busy !== null} onClick={() => void retry(job)}>
                    Retry
                  </Button>
                )}
              </li>
            ))}
          </ul>
        )}
      </Card>
    </div>
  );
}
