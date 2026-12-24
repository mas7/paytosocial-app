import type { ReactNode } from 'react';

import styles from './keyvalue.module.css';

export interface KeyValueRow {
  key: string;
  label: ReactNode;
  value: ReactNode;
  /** Render the value in the mono face (dates, money). */
  mono?: boolean;
}

/** Label-left / value-right rows separated by hairlines (13px). */
export default function KeyValueList({ rows }: { rows: KeyValueRow[] }) {
  return (
    <dl className={styles.list} style={{ margin: 0 }}>
      {rows.map((r) => (
        <div key={r.key} className={styles.row}>
          <dt className={styles.key}>{r.label}</dt>
          <dd className={`${styles.value} ${r.mono ? styles.mono : ''}`} style={{ margin: 0 }} suppressHydrationWarning>
            {r.value}
          </dd>
        </div>
      ))}
    </dl>
  );
}
