import styles from './charts.module.css';

/** Loading placeholder for a chart body (shimmer, never a spinner). */
export default function ChartSkeleton({ height = 160 }: { height?: number }) {
  return (
    <span
      className={styles.skeleton}
      style={{ height }}
      aria-busy="true"
      aria-label="Loading chart"
    />
  );
}
