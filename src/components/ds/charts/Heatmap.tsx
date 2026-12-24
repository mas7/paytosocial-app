'use client';

import { useState } from 'react';

import styles from './charts.module.css';
import { ease } from './useChartClock';

export interface HeatCell {
  row: number;
  col: number;
  value: number;
}

interface Props {
  /** rows × cols counts. */
  grid: number[][];
  rowLabels: string[];
  colLabels: string[];
  progress?: number;
  /** Hovered cell (null on leave) for a live subtitle. */
  onHover?: (cell: HeatCell | null) => void;
  emptyText?: string;
}

/** Weekday × hour grid; cells fade in as a diagonal wave, outline on hover, title tooltips. */
export default function Heatmap({
  grid,
  rowLabels,
  colLabels,
  progress = 1,
  onHover,
  emptyText = 'Publish your first post to see this',
}: Props) {
  const [hov, setHov] = useState<string | null>(null);
  const flat = grid.flat();
  const mx = Math.max(1, ...flat);
  const empty = !flat.some((v) => v > 0);
  const set = (cell: HeatCell | null) => {
    setHov(cell ? `${cell.row}-${cell.col}` : null);
    onHover?.(cell);
  };

  return (
    <div>
      <div
        className={styles.heat}
        style={{ gridTemplateColumns: `40px repeat(${colLabels.length}, 1fr)` }}
        role="img"
        aria-label={empty ? emptyText : 'Heatmap'}
      >
        <span />
        {colLabels.map((c, j) => (
          <span key={j} className={styles.heatCol}>
            {c}
          </span>
        ))}
        {grid.map((row, i) => [
          <span key={`r${i}`} className={styles.heatRow}>
            {rowLabels[i]}
          </span>,
          ...row.map((v, j) => {
            const delay = (i + j) / (grid.length + row.length);
            const t = ease((progress - delay * 0.6) / 0.4);
            const key = `${i}-${j}`;
            return (
              <div
                key={key}
                title={`${rowLabels[i]} ${colLabels[j]} · ${v}`}
                className={`${styles.heatCell} ${hov === key ? styles.heatCellHover : ''}`}
                style={{
                  background: v ? `rgba(29,78,216,${0.12 + 0.78 * (v / mx)})` : undefined,
                  opacity: t,
                  transform: `scale(${0.6 + 0.4 * t})`,
                }}
                onMouseEnter={() => set({ row: i, col: j, value: v })}
                onMouseLeave={() => set(null)}
              />
            );
          }),
        ])}
      </div>
      {empty && (
        <div className={styles.emptyText} style={{ marginTop: 10 }}>
          {emptyText}
        </div>
      )}
    </div>
  );
}
