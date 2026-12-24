'use client';

import { type ReactNode, useEffect, useMemo, useState, useTransition } from 'react';

import { useRouter } from 'next/navigation';

import {
  BarChart,
  Button,
  Donut,
  HealthStrip,
  Heatmap,
  LineChart,
  PlatformMark,
  Segmented,
  Tooltip,
  ease,
  useChartClock,
} from '@/components/ds';
import type { HealthItem, HeatCell } from '@/components/ds';
import {
  PLATFORM_COLORS,
  PLATFORM_NAMES,
  type PlatformKey,
} from '@/components/sections/hero-plan/platforms';

import PageHeader from '../PageHeader';
import styles from './analytics.module.css';

export type Range = '7d' | '30d' | '90d' | 'custom';

export interface PostEvent {
  /** ISO time the post published or failed. */
  t: string;
  kind: 'published' | 'failed';
  platform: PlatformKey | null;
}

export interface AnalyticsData {
  range: Range;
  days: number;
  start: string;
  end: string;
  events: PostEvent[];
  /** Stored user timezone; null → the browser's. */
  tz: string | null;
  /** Owner only: connected accounts that are disconnected or need attention. */
  system: { down: number; warn: number } | null;
}

const DAY = 24 * 60 * 60 * 1000;
const WEEKDAYS = ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'];
const HOURS = ['0', '3', '6', '9', '12', '15', '18', '21'];
const PERIODS = [
  { value: '7d' as Range, label: '7D' },
  { value: '30d' as Range, label: '30D' },
  { value: '90d' as Range, label: '90D' },
];
const int = (n: number) => Math.round(n).toLocaleString('en-US');

/** Calendar parts of an instant in a timezone. */
function parts(ms: number, tz: string) {
  const p: Record<string, string> = {};
  for (const x of new Intl.DateTimeFormat('en-US', {
    timeZone: tz,
    weekday: 'short',
    hour: 'numeric',
    hour12: false,
    year: 'numeric',
    month: 'numeric',
    day: 'numeric',
  }).formatToParts(new Date(ms)))
    p[x.type] = x.value;
  return {
    key: `${p.year}-${p.month}-${p.day}`,
    weekday: WEEKDAYS.indexOf(p.weekday),
    hour: Number(p.hour) % 24,
    label: `${p.month}/${p.day}`,
  };
}

function Tile({
  label,
  tip,
  value,
  sub,
}: {
  label: string;
  tip: string;
  value: ReactNode;
  sub: ReactNode;
}) {
  return (
    <div className={styles.tile}>
      <Tooltip content={tip}>
        <span className={styles.tileLabel} tabIndex={0}>
          {label}
        </span>
      </Tooltip>
      <div className={styles.tileValue}>{value}</div>
      <div className={styles.tileSub}>{sub}</div>
    </div>
  );
}

function ChartCard({
  title,
  sub,
  right,
  children,
}: {
  title: string;
  sub: ReactNode;
  right?: ReactNode;
  children: ReactNode;
}) {
  return (
    <div className={styles.card}>
      <div className={styles.cardHead}>
        <div>
          <div className={styles.cardTitle}>{title}</div>
          <div className={styles.cardSub}>{sub}</div>
        </div>
        {right}
      </div>
      {children}
    </div>
  );
}

export default function AnalyticsClient({ data }: { data: AnalyticsData }) {
  const router = useRouter();
  const [pending, startTransition] = useTransition();
  const { progress, replay } = useChartClock();
  const [tz] = useState(() => data.tz || Intl.DateTimeFormat().resolvedOptions().timeZone);
  const [heatHover, setHeatHover] = useState<HeatCell | null>(null);

  useEffect(() => replay(), [data.range, data.start, replay]);

  const d = useMemo(() => {
    let zone = tz;
    try {
      parts(0, zone);
    } catch {
      zone = 'UTC';
    }
    const endMs = Date.parse(data.end);
    const days = Array.from({ length: data.days }, (_, i) =>
      parts(endMs - (data.days - 1 - i) * DAY, zone)
    );
    const index = new Map(days.map((x, i) => [x.key, i]));
    const published = days.map(() => 0);
    const failed = days.map(() => 0);
    const heat = WEEKDAYS.map(() => HOURS.map(() => 0));
    const byNet = new Map<PlatformKey, number>();
    for (const e of data.events) {
      const p = parts(Date.parse(e.t), zone);
      const i = index.get(p.key);
      if (e.kind === 'failed') {
        if (i != null) failed[i]++;
        continue;
      }
      if (i != null) published[i]++;
      if (p.weekday >= 0) heat[p.weekday][Math.floor(p.hour / 3)]++;
      if (e.platform) byNet.set(e.platform, (byNet.get(e.platform) ?? 0) + 1);
    }
    let cum = 0;
    const publishedCum = published.map((v) => (cum += v));
    const totalP = published.reduce((a, b) => a + b, 0);
    const totalF = failed.reduce((a, b) => a + b, 0);
    const networks = [...byNet.entries()].sort((a, b) => b[1] - a[1]);
    const fmt = (ms: number) =>
      new Date(ms).toLocaleDateString('en-US', { month: 'short', day: 'numeric', timeZone: zone });
    return {
      zone,
      labels: days.map((x, i) => (data.days <= 7 ? WEEKDAYS[x.weekday] : x.label) ?? String(i)),
      published,
      failed,
      publishedCum,
      heat,
      networks,
      totalP,
      totalF,
      rangeLabel: `${fmt(Date.parse(data.start))} – ${fmt(endMs)} · ${zone}`,
    };
  }, [data, tz]);

  const T = ease(progress);
  const rate = d.totalP + d.totalF ? (d.totalP / (d.totalP + d.totalF)) * 100 : null;
  const top = d.networks[0];

  const health: HealthItem[] | null = data.system && [
    data.system.down
      ? { label: 'Platforms', status: 'down', note: `${data.system.down} disconnected` }
      : data.system.warn
        ? { label: 'Platforms', status: 'warn', note: `${data.system.warn} token expiring` }
        : { label: 'Platforms', status: 'ok', note: 'all healthy' },
  ];

  return (
    <>
      <PageHeader
        title="Analytics"
        subline={`Last ${data.days} days`}
        actions={
          <>
            <span className={styles.rangeLabel}>{d.rangeLabel}</span>
            <Segmented
              items={PERIODS}
              value={data.range}
              mono
              aria-label="Period"
              onChange={(v) =>
                startTransition(() => router.push(`/dashboard/analytics?range=${v}`))
              }
            />
            <Button variant="secondary" onClick={replay}>
              <svg
                width="14"
                height="14"
                viewBox="0 0 16 16"
                fill="none"
                stroke="currentColor"
                strokeWidth="1.6"
                aria-hidden="true"
              >
                <path d="M13 8A5 5 0 113.5 5.5M3 2v4h4" />
              </svg>
              Replay
            </Button>
          </>
        }
      />

      <div className={`${styles.body} ${pending ? styles.pending : ''}`}>
        <div className={styles.tiles}>
          <Tile
            label="Published"
            tip="Posts the network confirmed in this period."
            value={int(d.totalP * T)}
            sub={`in the last ${data.days} days`}
          />
          <Tile
            label="Networks"
            tip="Platforms with at least one published post in this period."
            value={int(d.networks.length * T)}
            sub="with a published post"
          />
          <Tile
            label="Success rate"
            tip="Published ÷ (published + failed)."
            value={rate == null ? '—' : `${Math.round(rate * T)}%`}
            sub={`${d.totalF} failed`}
          />
          <Tile
            label="Most active"
            tip="Network with the most published posts in this period."
            value={
              top ? (
                <span className={styles.network}>
                  <PlatformMark platform={top[0]} size={20} />
                  {PLATFORM_NAMES[top[0]]}
                </span>
              ) : (
                '—'
              )
            }
            sub={top ? `${top[1]} published` : 'No posts yet'}
          />
        </div>

        {d.totalP === 0 && <p className={styles.empty}>No published posts in this period</p>}

        <div className={styles.row1}>
          <ChartCard
            title="Posts per day"
            sub={
              <>
                <span className={styles.mono}>{d.totalP}</span> published ·{' '}
                <span className={`${styles.mono} ${styles.danger}`}>{d.totalF}</span> failed
              </>
            }
            right={
              <div className={styles.legend}>
                <span>
                  <i style={{ background: 'var(--brand-600)' }} />
                  Published
                </span>
                <span>
                  <i style={{ background: 'var(--danger-line-strong)' }} />
                  Failed
                </span>
              </div>
            }
          >
            <BarChart
              series={d.published}
              secondary={d.failed}
              labels={d.labels}
              progress={progress}
            />
          </ChartCard>
          <ChartCard title="By network" sub="Share of published posts">
            <Donut
              parts={d.networks.map(([k, n]) => ({
                label: PLATFORM_NAMES[k],
                n,
                color: PLATFORM_COLORS[k],
                icon: <PlatformMark platform={k} />,
              }))}
              progress={progress}
            />
          </ChartCard>
        </div>

        <div className={styles.row2}>
          <ChartCard
            title="Published, cumulative"
            sub={
              <>
                Posts live in this period · <span className={styles.mono}>{int(d.totalP)}</span>
              </>
            }
          >
            <LineChart series={d.publishedCum} labels={d.labels} progress={progress} format={int} />
          </ChartCard>
          <ChartCard
            title="When you publish"
            sub={
              heatHover
                ? `${WEEKDAYS[heatHover.row]} ${HOURS[heatHover.col]}:00 · ${heatHover.value} post${heatHover.value === 1 ? '' : 's'}`
                : `Weekday × hour · ${d.zone}`
            }
          >
            <Heatmap
              grid={d.heat}
              rowLabels={WEEKDAYS}
              colLabels={HOURS}
              progress={progress}
              onHover={setHeatHover}
            />
          </ChartCard>
        </div>

        {health && <HealthStrip items={health} />}
      </div>
    </>
  );
}
