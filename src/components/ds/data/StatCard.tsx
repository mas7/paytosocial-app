import type { ReactNode } from 'react';

import Card from '@/components/ds/Card';

import styles from './data.module.css';

/** KPI card: 13px label, 30px mono value, 12px sub line, optional badge and 4px progress bar. */
export default function StatCard({
  label,
  value,
  sub,
  badge,
  progress,
  hover,
  onClick,
}: {
  label: string;
  /** Rendered in mono; pass nodes to colour parts (e.g. the "/3"). */
  value: ReactNode;
  sub?: ReactNode;
  /** Badge shown at the right of the label row. */
  badge?: ReactNode;
  /** 0–1 fills the success bar. */
  progress?: number;
  /** Clickable card: hairline darkens and shadow lifts on hover. */
  hover?: boolean;
  onClick?: () => void;
}) {
  return (
    <Card className={styles.stat} hover={hover} onClick={onClick}>
      {badge ? (
        <div className={styles.statHead}>
          <span className={styles.statLabel}>{label}</span>
          {badge}
        </div>
      ) : (
        <span className={styles.statLabel}>{label}</span>
      )}
      <div className={styles.statValue}>{value}</div>
      {sub && <div className={styles.statSub}>{sub}</div>}
      {progress !== undefined && (
        <div
          className={styles.statBar}
          role="progressbar"
          aria-valuenow={Math.round(progress * 100)}
          aria-valuemin={0}
          aria-valuemax={100}
        >
          <span style={{ width: `${Math.min(1, Math.max(0, progress)) * 100}%` }} />
        </div>
      )}
    </Card>
  );
}
