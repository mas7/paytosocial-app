import type { ReactNode } from 'react';

import styles from './charts.module.css';
import { ease } from './useChartClock';

export interface RateRow {
  label: string;
  /** Leading mark, e.g. `<PlatformMark platform="li" />`. */
  icon?: ReactNode;
  published: number;
  failed: number;
}

/** Per-platform stacked bars: published (brand) vs failed (danger-line-strong) with a mono success %. */
export default function RateBars({ rows, progress = 1 }: { rows: RateRow[]; progress?: number }) {
  const t = ease(progress);
  return (
    <div className={styles.rates}>
      {rows.map((r) => {
        const total = r.published + r.failed;
        const ok = total ? r.published / total : 0;
        return (
          <div
            key={r.label}
            className={styles.rateRow}
            title={`${r.label} · ${r.published} published · ${r.failed} failed`}
          >
            <span className={styles.rateLabel}>
              {r.icon}
              {r.label}
            </span>
            <span
              className={styles.rateTrack}
              role="img"
              aria-label={`${r.label} ${Math.round(ok * 100)}% success`}
            >
              <span className={styles.rateOk} style={{ width: `${ok * 100 * t}%` }} />
              <span className={styles.rateFail} style={{ width: `${(1 - ok) * 100 * t}%` }} />
            </span>
            <span className={styles.ratePct}>{total ? `${Math.round(ok * 100 * t)}%` : '—'}</span>
          </div>
        );
      })}
    </div>
  );
}
