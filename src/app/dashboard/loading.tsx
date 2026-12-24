import { Skeleton } from '@/components/ds';

import styles from './shell.module.css';

/** Route-level skeleton: title, four stat blocks, one large panel. */
export default function DashboardLoading() {
  return (
    <div className={styles.skelPage} aria-busy="true" aria-label="Loading">
      <div>
        <Skeleton width={220} height={24} radius={6} />
        <div style={{ height: 8 }} />
        <Skeleton width={320} height={14} />
      </div>
      <div className={styles.skelStats}>
        {[0, 1, 2, 3].map((i) => (
          <Skeleton key={i} height={96} radius={8} />
        ))}
      </div>
      <Skeleton height={420} radius={8} />
    </div>
  );
}
