'use client';

import { type ReactNode, useState } from 'react';

import styles from './charts.module.css';
import { ease } from './useChartClock';

export interface DonutPart {
  label: string;
  n: number;
  color: string;
  /** Legend mark; defaults to a colour swatch (use `PlatformMark` for platforms). */
  icon?: ReactNode;
}

interface Props {
  parts: DonutPart[];
  progress?: number;
  emptyText?: string;
}

/** 140px ring that sweeps once around; legend with counts and percent; hover thickens the arc, dims the rest. */
export default function Donut({
  parts,
  progress = 1,
  emptyText = 'Publish your first post to see this',
}: Props) {
  const [hov, setHov] = useState<number | null>(null);
  const T = ease(progress);
  const size = 140;
  const r = 54;
  const c = 2 * Math.PI * r;
  const total = parts.reduce((a, p) => a + p.n, 0);
  const starts: number[] = [];
  for (let i = 0, acc = 0; i < parts.length; i++) {
    starts.push(acc);
    acc += total ? parts[i].n / total : 0;
  }

  return (
    <div className={styles.donut}>
      <svg
        width={size}
        height={size}
        viewBox={`0 0 ${size} ${size}`}
        className={styles.donutRing}
        role="img"
        aria-label={total ? 'Donut chart' : emptyText}
      >
        <circle cx={size / 2} cy={size / 2} r={r} className={styles.donutTrack} />
        {parts.map((p, i) => {
          const frac = total ? p.n / total : 0;
          const start = starts[i];
          const shown = Math.max(0, Math.min(frac, T - start));
          return (
            <circle
              key={i}
              cx={size / 2}
              cy={size / 2}
              r={r}
              stroke={p.color}
              strokeDasharray={`${c * shown} ${c}`}
              strokeDashoffset={-c * start}
              className={`${styles.donutArc} ${hov === i ? styles.donutArcHover : ''}`}
              onMouseEnter={() => setHov(i)}
              onMouseLeave={() => setHov(null)}
            />
          );
        })}
      </svg>
      {total ? (
        <div className={styles.legend}>
          {parts.map((p, i) => (
            <div
              key={i}
              className={`${styles.legendRow} ${hov != null && hov !== i ? styles.legendDim : ''}`}
              onMouseEnter={() => setHov(i)}
              onMouseLeave={() => setHov(null)}
            >
              {p.icon ?? <span className={styles.swatch} style={{ background: p.color }} />}
              <span className={styles.legendLabel}>{p.label}</span>
              <span className={styles.legendCount}>{Math.round(p.n * T)}</span>
              <span className={styles.legendPct}>{Math.round((p.n / total) * 100)}%</span>
            </div>
          ))}
        </div>
      ) : (
        <div className={styles.emptyText} style={{ flex: 1 }}>
          {emptyText}
        </div>
      )}
    </div>
  );
}
