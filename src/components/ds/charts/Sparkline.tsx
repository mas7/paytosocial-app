import styles from './charts.module.css';
import { ease } from './useChartClock';

interface Props {
  data: number[];
  /** Clock progress 0–1; the line draws left to right. */
  progress?: number;
  width?: number;
  height?: number;
}

/** 72×28 brand line for stat tiles. */
export default function Sparkline({ data, progress = 1, width = 72, height = 28 }: Props) {
  if (data.length < 2) return <svg width={width} height={height} aria-hidden="true" />;
  const mx = Math.max(1, ...data);
  const mn = Math.min(...data);
  const span = mx - mn || 1;
  const pts = data.map((v, i) => [
    (i / (data.length - 1)) * (width - 2) + 1,
    height - 2 - ((v - mn) / span) * (height - 4),
  ]);
  const d = pts.map((p, i) => `${i ? 'L' : 'M'}${p[0].toFixed(1)} ${p[1].toFixed(1)}`).join(' ');
  const len = pts.reduce(
    (a, p, i) => (i ? a + Math.hypot(p[0] - pts[i - 1][0], p[1] - pts[i - 1][1]) : 0),
    0
  );
  return (
    <svg
      width={width}
      height={height}
      viewBox={`0 0 ${width} ${height}`}
      aria-hidden="true"
      style={{ flex: 'none' }}
    >
      <path
        d={d}
        className={styles.line}
        strokeWidth={1.5}
        strokeDasharray={len}
        strokeDashoffset={len * (1 - ease(progress))}
      />
    </svg>
  );
}
