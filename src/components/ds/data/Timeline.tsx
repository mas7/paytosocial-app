import type { ReactNode } from 'react';

import styles from './data.module.css';

export type TimelineTone = 'muted' | 'brand' | 'success' | 'warning' | 'danger';

export interface TimelineItem {
  text: ReactNode;
  /** Mono time on the right, e.g. "Sep 16, 09:00" or "—". */
  at: string;
  tone?: TimelineTone;
}

const DOT: Record<TimelineTone, string> = {
  muted: 'var(--ink-400)',
  brand: 'var(--brand-600)',
  success: 'var(--success)',
  warning: 'var(--warning-dot)',
  danger: 'var(--danger)',
};

/** Vertical list of events: 8px tone dot · text · mono time (the expanded-row / post-detail timeline). */
export default function Timeline({ items }: { items: TimelineItem[] }) {
  return (
    <div style={{ display: 'flex', flexDirection: 'column', gap: 8 }}>
      {items.map((t, i) => (
        <div key={i} className={styles.tl}>
          <span className={styles.tlDot} style={{ background: DOT[t.tone ?? 'muted'] }} aria-hidden="true" />
          <span>{t.text}</span>
          <span className={styles.tlAt} suppressHydrationWarning>
            {t.at}
          </span>
        </div>
      ))}
    </div>
  );
}
