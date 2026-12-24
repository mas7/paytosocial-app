import styles from './charts.module.css';

/** In-SVG dark tooltip: one mono line per series, kept inside the viewBox. */
export default function Tooltip({
  x,
  y,
  lines,
  width,
}: {
  x: number;
  y: number;
  lines: string[];
  width: number;
}) {
  const w = Math.max(...lines.map((l) => l.length)) * 6.6 + 16;
  const h = 8 + lines.length * 15;
  const bx = Math.max(0, Math.min(width - w, x - w / 2));
  const by = Math.max(0, y - h - 10);
  return (
    <g style={{ pointerEvents: 'none' }}>
      <rect x={bx} y={by} width={w} height={h} rx={5} className={styles.tipBox} />
      {lines.map((l, i) => (
        <text
          key={i}
          x={bx + w / 2}
          y={by + 15 + i * 15}
          textAnchor="middle"
          className={styles.tipText}
        >
          {l}
        </text>
      ))}
    </g>
  );
}
