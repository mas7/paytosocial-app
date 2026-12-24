'use client';

import { useState } from 'react';

import Tooltip from './Tooltip';
import styles from './charts.module.css';
import { ease } from './useChartClock';

/**
 * Stable id for the gradient's `url(#…)` reference. `useId` is not usable here: its value
 * depends on the render tree's shape, so a chart streamed inside the dashboard shell hydrated
 * with a different id than the server sent, and React reported an attribute mismatch. Hashing
 * the series gives the same id on both sides and stays unique between charts on a page.
 */
function seriesId(series: number[], w: number, h: number) {
  let hash = 0x811c9dc5;
  for (const ch of `${w}x${h}:${series.join(',')}`) {
    hash = Math.imul(hash ^ ch.charCodeAt(0), 0x01000193) >>> 0;
  }
  return `ag${hash.toString(36)}`;
}

interface Props {
  series: number[];
  labels: string[];
  progress?: number;
  width?: number;
  height?: number;
  /** Value formatter for the tooltip, e.g. `(v) => `$${v.toFixed(2)}``. */
  format?: (v: number) => string;
  /** Horizontal dashed line with a right-aligned label (e.g. Buffer $18/mo). */
  reference?: { value: number; label: string };
  emptyText?: string;
}

/** Line draws left to right with the area following the pen; hover shows a crosshair, point and tooltip. */
export default function LineChart({
  series,
  labels,
  progress = 1,
  width: W = 560,
  height: H = 160,
  format = (v) => String(v),
  reference,
  emptyText = 'Publish your first post to see this',
}: Props) {
  const id = seriesId(series, W, H);
  const [hov, setHov] = useState<number | null>(null);
  const padL = 36;
  const padB = 22;
  const pw = W - padL - 8;
  const ph = H - padB - 10;
  const empty = !series.some((v) => v > 0);
  const mx = Math.max(1, ...series, reference?.value ?? 0);
  const pts = series.map(
    (v, i) => [padL + i * (pw / (series.length - 1 || 1)), 10 + ph - (v / mx) * ph] as const
  );
  const d = pts.map((p, i) => `${i ? 'L' : 'M'}${p[0].toFixed(1)} ${p[1].toFixed(1)}`).join(' ');
  const len = pts.reduce(
    (a, p, i) => (i ? a + Math.hypot(p[0] - pts[i - 1][0], p[1] - pts[i - 1][1]) : 0),
    0
  );
  const prog = ease(progress);
  const area = pts.length
    ? `${d} L ${pts[pts.length - 1][0]} ${10 + ph} L ${padL} ${10 + ph} Z`
    : '';
  const every = labels.length <= 8 ? 1 : Math.ceil(labels.length / 6);
  const refY = reference ? 10 + ph - (reference.value / mx) * ph : 0;

  return (
    <svg
      viewBox={`0 0 ${W} ${H}`}
      className={styles.svg}
      role="img"
      aria-label={empty ? emptyText : 'Line chart'}
      onMouseLeave={() => setHov(null)}
    >
      <defs>
        <linearGradient id={`ag${id}`} x1="0" y1="0" x2="0" y2="1">
          <stop offset="0%" stopColor="#1D4ED8" stopOpacity={0.18} />
          <stop offset="100%" stopColor="#1D4ED8" stopOpacity={0} />
        </linearGradient>
        <clipPath id={`cp${id}`}>
          <rect x={padL} y={0} width={pw * prog + 2} height={H} />
        </clipPath>
      </defs>
      {[0, 0.5, 1].map((f) => (
        <line
          key={f}
          x1={padL}
          x2={W}
          y1={10 + ph - f * ph}
          y2={10 + ph - f * ph}
          className={styles.grid}
        />
      ))}
      {[0, 0.5, 1].map((f) => (
        <text
          key={f}
          x={padL - 8}
          y={10 + ph - f * ph + 4}
          textAnchor="end"
          className={styles.axis}
        >
          {empty ? '' : format(mx * f)}
        </text>
      ))}
      {empty && (
        <text x={padL + pw / 2} y={10 + ph / 2 + 4} textAnchor="middle" className={styles.empty}>
          {emptyText}
        </text>
      )}
      {!empty && reference && (
        <g style={{ opacity: prog }}>
          <line x1={padL} x2={W} y1={refY} y2={refY} className={styles.reference} />
          <text x={W} y={refY - 4} textAnchor="end" className={styles.axisSm}>
            {reference.label}
          </text>
        </g>
      )}
      {!empty && (
        <>
          <path d={area} fill={`url(#ag${id})`} clipPath={`url(#cp${id})`} />
          <path
            d={d}
            className={styles.line}
            strokeDasharray={len}
            strokeDashoffset={len * (1 - prog)}
          />
          {pts.map((p, i) => (
            <rect
              key={i}
              x={p[0] - pw / series.length / 2}
              y={0}
              width={pw / series.length}
              height={H}
              fill="transparent"
              onMouseEnter={() => setHov(i)}
            />
          ))}
          {hov != null && (
            <g>
              <line
                x1={pts[hov][0]}
                x2={pts[hov][0]}
                y1={10}
                y2={10 + ph}
                className={styles.crosshair}
              />
              <circle cx={pts[hov][0]} cy={pts[hov][1]} r={4} className={styles.point} />
              <Tooltip
                width={W}
                x={pts[hov][0]}
                y={pts[hov][1]}
                lines={[`${labels[hov] ?? ''} · ${format(series[hov])}`]}
              />
            </g>
          )}
        </>
      )}
      {labels.map((l, i) =>
        i % every === 0 && pts[i] ? (
          <text key={i} x={pts[i][0]} y={H - 6} textAnchor="middle" className={styles.axisSm}>
            {l}
          </text>
        ) : null
      )}
    </svg>
  );
}
