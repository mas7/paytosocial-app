'use client';

import { useMemo, useState } from 'react';

import { Button } from '@/components/ds';
import {
  PLATFORM_COLORS,
  PLATFORM_NAMES,
  type PlatformKey,
} from '@/components/sections/hero-plan/platforms';

import BarChart from './BarChart';
import ChartSkeleton from './ChartSkeleton';
import Donut from './Donut';
import HealthStrip from './HealthStrip';
import Heatmap, { type HeatCell } from './Heatmap';
import LineChart from './LineChart';
import PlatformMark from './PlatformMark';
import RateBars from './RateBars';
import StatTile from './StatTile';
import styles from './charts.module.css';
import { useChartClock } from './useChartClock';

type Period = '7D' | '30D' | '90D';
const PERIODS: Period[] = ['7D', '30D', '90D'];
const DAYS: Record<Period, number> = { '7D': 7, '30D': 30, '90D': 90 };
const RANGE: Record<Period, string> = {
  '7D': 'Last 7 days',
  '30D': 'Last 30 days',
  '90D': 'Last 90 days',
};
const PLATFORMS: PlatformKey[] = ['li', 'x', 'ig', 'fb', 'tt'];
const WEEKDAYS = ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'];
const HOURS = ['0', '3', '6', '9', '12', '15', '18', '21'];
const END = new Date(2026, 8, 4);
const usd = (v: number) => `$${v.toFixed(2)}`;
const count = (v: number) => Math.round(v).toLocaleString('en-US');
const PLAN = 49; // $ per month · everything unlimited
const BUFFER = 6 * 12; // Essentials · $6 per channel, 12 channels

/** Deterministic PRNG so server and client render the same numbers. */
function rng(seed: number) {
  return () => {
    seed = (seed * 1664525 + 1013904223) % 4294967296;
    return seed / 4294967296;
  };
}

function buildData(period: Period) {
  const n = DAYS[period];
  const r = rng(n * 7919);
  const labels: string[] = [];
  const published: number[] = [];
  const failed: number[] = [];
  const cumulative: number[] = [];
  let cum = 0;
  for (let i = 0; i < n; i++) {
    const d = new Date(END);
    d.setDate(END.getDate() - (n - 1 - i));
    const weekend = d.getDay() === 0 || d.getDay() === 6;
    labels.push(n <= 7 ? WEEKDAYS[(d.getDay() + 6) % 7] : `${d.getMonth() + 1}/${d.getDate()}`);
    const p = Math.round(r() * (weekend ? 3 : 7) + (weekend ? 0 : 1));
    published.push(p);
    failed.push(r() < 0.18 ? 1 : 0);
    cum += p;
    cumulative.push(cum);
  }
  const totalP = published.reduce((a, b) => a + b, 0);
  const totalF = failed.reduce((a, b) => a + b, 0);
  const weights = [0.32, 0.26, 0.2, 0.14, 0.08];
  const byPlatform = PLATFORMS.map((k, i) => ({
    k,
    n: Math.max(1, Math.round(totalP * weights[i])),
  }));
  const rates = PLATFORMS.map((k, i) => ({
    k,
    published: byPlatform[i].n,
    failed: k === 'tt' ? Math.max(1, Math.round(totalF * 0.5)) : Math.round(totalF * 0.12),
  }));
  const heat = WEEKDAYS.map((_, i) =>
    HOURS.map((_, j) => Math.round(r() * (j >= 3 && j <= 6 && i < 5 ? 8 : 2) * (n / 30)))
  );
  const spark = (k: number) =>
    Array.from({ length: 8 }, (_, i) =>
      Math.round(
        published
          .slice(Math.floor((i * n) / 8), Math.floor(((i + 1) * n) / 8))
          .reduce((a, b) => a + b, 0) *
          k +
          1
      )
    );
  return { labels, published, failed, cumulative, totalP, totalF, byPlatform, rates, heat, spark };
}

function Segmented({ value, onChange }: { value: Period; onChange: (p: Period) => void }) {
  return (
    <div className={styles.segmented} role="tablist" aria-label="Period">
      {PERIODS.map((p) => (
        <button
          key={p}
          type="button"
          role="tab"
          aria-selected={p === value}
          className={`${styles.segBtn} ${p === value ? styles.segOn : ''}`}
          onClick={() => onChange(p)}
        >
          {p}
        </button>
      ))}
    </div>
  );
}

function Card({
  title,
  sub,
  right,
  children,
}: {
  title: string;
  sub: React.ReactNode;
  right?: React.ReactNode;
  children: React.ReactNode;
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

/** Gallery: the full "Charts & analytics" section with live period switching and Replay. */
export default function ChartsShowcase() {
  const [period, setPeriod] = useState<Period>('30D');
  const [heatHover, setHeatHover] = useState<HeatCell | null>(null);
  const { progress, replay } = useChartClock();
  const d = useMemo(() => buildData(period), [period]);
  const months = DAYS[period] / 30;
  const plan = PLAN * months;
  const buffer = BUFFER * months;
  const previous = Math.round(d.totalP / 1.12);

  const changePeriod = (p: Period) => {
    setPeriod(p);
    replay();
  };

  return (
    <section id="charts" className={styles.section}>
      <div className={styles.chartHead}>
        <div>
          <div className={styles.eyebrow}>COMPONENTS</div>
          <h2 className={styles.h2}>Charts &amp; analytics</h2>
          <p className={styles.lead}>
            Live. Change the period, hover any series, hit Replay. Everything runs off one 1.6s
            clock: bars settle with a lightly damped spring, lines draw with the area following the
            pen, the donut sweeps once around the ring, heatmap cells fade in as a diagonal wave,
            numbers count up in sync. One brand colour for the primary series; platform colours only
            where the platform is the dimension.
          </p>
        </div>
        <div className={styles.chartActions}>
          <Segmented value={period} onChange={changePeriod} />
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
        </div>
      </div>

      <div className={styles.statsGrid}>
        <StatTile
          label="Posts published"
          value={d.totalP}
          delta="+12%"
          deltaTone="up"
          sub={`vs previous ${DAYS[period]} days`}
          spark={d.spark(1)}
          progress={progress}
        />
        <StatTile
          label="Average post cost"
          value={plan / Math.max(1, d.totalP)}
          format={usd}
          delta="9%"
          deltaTone="down"
          sub="$49/month · everything unlimited"
          spark={d.spark(0.5)}
          progress={progress}
        />
        <StatTile
          label="Failed"
          value={d.totalF}
          delta="−2"
          deltaTone="down"
          sub="Across all platforms"
          spark={d.spark(0.2)}
          progress={progress}
        />
        <StatTile
          label="Saved vs Buffer"
          value={Math.max(0, buffer - plan)}
          format={usd}
          delta={`${Math.round((1 - PLAN / BUFFER) * 100)}%`}
          deltaTone="up"
          sub={`Buffer would be ${usd(buffer)} for 12 channels`}
          spark={d.spark(0.5)}
          progress={progress}
        />
      </div>

      <div className={styles.primaryGrid}>
        <Card
          title="Posts over time"
          sub={
            <>
              {RANGE[period]} · <span className={styles.mono}>{d.totalP}</span> published ·{' '}
              <span className={styles.mono} style={{ color: 'var(--danger)' }}>
                {d.totalF}
              </span>{' '}
              failed
            </>
          }
          right={
            <div className={styles.legendInline}>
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
        </Card>
        <Card title="Posts by platform" sub="Share of published posts">
          <Donut
            parts={d.byPlatform.map((p) => ({
              label: PLATFORM_NAMES[p.k],
              n: p.n,
              color: PLATFORM_COLORS[p.k],
              icon: <PlatformMark platform={p.k} />,
            }))}
            progress={progress}
          />
        </Card>
      </div>

      <div className={styles.threeGrid}>
        <Card
          title="Published to date"
          sub={
            <>
              Cumulative · <span className={styles.mono}>{count(d.totalP)}</span> posts
            </>
          }
          right={
            <div
              style={{
                fontSize: 12,
                color: 'var(--ink-400)',
                display: 'flex',
                alignItems: 'center',
                gap: 6,
              }}
            >
              <span style={{ width: 14, borderTop: '1px dashed var(--ink-400)' }} />
              Previous period
            </div>
          }
        >
          <LineChart
            series={d.cumulative}
            labels={d.labels}
            progress={progress}
            format={count}
            reference={{ value: previous, label: `Previous ${count(previous)}` }}
          />
        </Card>
        <Card
          title="Best times to post"
          sub={
            <>
              Posts by weekday and hour ·{' '}
              {heatHover
                ? `${WEEKDAYS[heatHover.row]} ${HOURS[heatHover.col]}:00 · ${heatHover.value} posts`
                : 'hover a cell'}
            </>
          }
        >
          <Heatmap
            grid={d.heat}
            rowLabels={WEEKDAYS}
            colLabels={HOURS}
            progress={progress}
            onHover={setHeatHover}
          />
        </Card>
        <div style={{ display: 'flex', flexDirection: 'column', gap: 16, minWidth: 0 }}>
          <Card title="Success rate" sub="Published vs failed, by platform">
            <RateBars
              rows={d.rates.map((r) => ({
                label: PLATFORM_NAMES[r.k],
                icon: <PlatformMark platform={r.k} />,
                published: r.published,
                failed: r.failed,
              }))}
              progress={progress}
            />
          </Card>
          <HealthStrip
            items={[
              { label: 'Database', status: 'ok' },
              { label: 'Payments', status: 'ok' },
              { label: 'Platforms', status: 'warn', note: 'TikTok degraded' },
            ]}
          />
        </div>
      </div>

      <div className={styles.threeGrid}>
        <Card title="Empty state" sub="Axes stay, one-line prompt">
          <BarChart series={[]} labels={[]} height={140} />
        </Card>
        <Card title="Loading state" sub="Skeleton, not a spinner">
          <ChartSkeleton height={140} />
        </Card>
        <Card title="Empty donut" sub="Track ring + prompt">
          <Donut parts={[]} />
        </Card>
      </div>

      <div className={styles.captions}>
        <div>
          <b>Empty &amp; loading.</b> Charts with no data show the axes and a one-line prompt
          (&ldquo;Publish your first post to see this&rdquo;), never a blank card. Loading uses the
          skeleton, not a spinner.
        </div>
        <div>
          <b>Tooltips.</b> Dark tooltip follows the pointer, mono values, one line per series. Bars
          highlight to brand-700 on hover; line shows a crosshair and point.
        </div>
        <div>
          <b>Motion.</b> Enter once on load and on period change (600ms, ease-out). Hover
          transitions 120ms. Nothing loops except the health pulse.
        </div>
      </div>
    </section>
  );
}
