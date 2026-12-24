'use client';

import { useState } from 'react';

import Tooltip from './Tooltip';
import styles from './charts.module.css';
import { spring } from './useChartClock';

interface Props {
  /** Primary series (published). */
  series: number[];
  labels: string[];
  /** Stacked on top in danger-line-strong (failed). */
  secondary?: number[];
  progress?: number;
  width?: number;
  height?: number;
  /** Tooltip lines per index; defaults to "label · n published" (+ "n failed"). */
  tip?: (i: number) => string[];
  emptyText?: string;
}

/** Bars settle with a lightly damped spring, staggered 20ms per bar; hover → brand-700 + dark tooltip. */
export default function BarChart({
  series,
  labels,
  secondary,
  progress = 1,
  width: W = 560,
  height: H = 180,
  tip,
  emptyText = 'Publish your first post to see this',
}: Props) {
  const [hov, setHov] = useState<number | null>(null);
  const padL = 36;
  const padB = 22;
  const pw = W - padL - 8;
  const ph = H - padB - 10;
  const totals = series.map((v, i) => v + (secondary?.[i] ?? 0));
  const empty = !totals.some((v) => v > 0);
  const mx = Math.max(1, ...totals);
  const bw = pw / Math.max(1, series.length);
  const every = series.length <= 12 ? 1 : Math.ceil(series.length / 6);

  return (
    <svg
      viewBox={`0 0 ${W} ${H}`}
      className={styles.svg}
      role="img"
      aria-label={empty ? emptyText : 'Bar chart'}
    >
      {[0, 0.5, 1].map((f) => {
        const y = 10 + ph - f * ph;
        return (
          <g key={f}>
            <line x1={padL} x2={W} y1={y} y2={y} className={styles.grid} />
            <text x={padL - 8} y={y + 4} textAnchor="end" className={styles.axis}>
              {empty ? '' : Math.round(mx * f)}
            </text>
          </g>
        );
      })}
      {empty && (
        <text x={padL + pw / 2} y={10 + ph / 2 + 4} textAnchor="middle" className={styles.empty}>
          {emptyText}
        </text>
      )}
      {!empty &&
        series.map((v, i) => {
          const t = spring((progress - i * 0.02) / 0.8);
          const bh = (v / mx) * ph * t;
          const fh = ((secondary?.[i] ?? 0) / mx) * ph * t;
          const x = padL + i * bw + bw * 0.2;
          const on = hov === i;
          return (
            <g key={i} onMouseEnter={() => setHov(i)} onMouseLeave={() => setHov(null)}>
              <rect x={padL + i * bw} y={0} width={bw} height={H} fill="transparent" />
              <rect
                x={x}
                y={10 + ph - bh}
                width={bw * 0.6}
                height={Math.max(0, bh)}
                rx={2}
                className={[styles.bar, !v ? styles.barZero : '', on ? styles.barHover : '']
                  .filter(Boolean)
                  .join(' ')}
              />
              {fh > 0 && (
                <rect
                  x={x}
                  y={10 + ph - bh - fh}
                  width={bw * 0.6}
                  height={fh}
                  rx={2}
                  className={styles.barFailed}
                />
              )}
              {labels[i] && i % every === 0 && (
                <text x={x + bw * 0.3} y={H - 6} textAnchor="middle" className={styles.axisSm}>
                  {labels[i]}
                </text>
              )}
            </g>
          );
        })}
      {hov != null && !empty && (
        <Tooltip
          width={W}
          x={padL + hov * bw + bw / 2}
          y={10 + ph - (totals[hov] / mx) * ph}
          lines={
            tip
              ? tip(hov)
              : [
                  `${labels[hov] ?? ''} · ${series[hov]} published`,
                  ...(secondary ? [`${secondary[hov] ?? 0} failed`] : []),
                ]
          }
        />
      )}
    </svg>
  );
}
