import Card from '@/components/ds/Card';

import styles from './data.module.css';

/** Shimmering placeholder block. */
export default function Skeleton({
  width = '100%',
  height = 12,
  radius = 4,
  circle,
}: {
  width?: number | string;
  height?: number | string;
  radius?: number;
  /** Round; uses `width` for both axes. */
  circle?: boolean;
}) {
  return (
    <span
      className={styles.skel}
      aria-hidden="true"
      style={{ width, height: circle ? width : height, borderRadius: circle ? '50%' : radius }}
    />
  );
}

/** Avatar + two lines, a 64px block, and a short line. */
export function SkeletonCard() {
  return (
    <Card padded={false} className={styles.skelCard} aria-busy="true">
      <div className={styles.skelRow}>
        <Skeleton width={32} circle />
        <div className={styles.skelLines}>
          <Skeleton width="60%" height={12} />
          <Skeleton width="35%" height={10} />
        </div>
      </div>
      <Skeleton height={64} radius={6} />
      <Skeleton width="40%" height={12} />
    </Card>
  );
}
