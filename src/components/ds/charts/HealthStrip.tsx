import styles from './charts.module.css';

export type HealthStatus = 'ok' | 'warn' | 'down';

export interface HealthItem {
  label: string;
  status: HealthStatus;
  /** e.g. "TikTok degraded". */
  note?: string;
}

const DOT = { ok: '', warn: styles.healthWarn, down: styles.healthDown };
const NOTE = { ok: '', warn: styles.healthNoteWarn, down: styles.healthNoteDown };

/** "SYSTEM · Database · Payments · Platforms" strip; warn dots pulse (the only looping motion). */
export default function HealthStrip({
  items,
  title = 'System',
}: {
  items: HealthItem[];
  title?: string;
}) {
  return (
    <div className={styles.health} role="status">
      <span className={styles.healthTitle}>{title}</span>
      {items.map((it) => (
        <span key={it.label} className={styles.healthItem}>
          <span className={`${styles.healthDot} ${DOT[it.status]}`} aria-hidden="true" />
          {it.label}
          {it.note && (
            <span className={`${styles.healthNote} ${NOTE[it.status]}`}> · {it.note}</span>
          )}
        </span>
      ))}
    </div>
  );
}
