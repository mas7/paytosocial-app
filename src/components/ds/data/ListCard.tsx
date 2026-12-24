import type { ReactNode } from 'react';

import Link from 'next/link';

import Card from '@/components/ds/Card';
import type { PlatformKey } from '@/components/sections/hero-plan/platforms';

import PlatformIcon from './PlatformIcon';
import styles from './data.module.css';

export interface ListRow {
  key: string;
  platform: PlatformKey;
  /** 14/500, single line. */
  primary: ReactNode;
  /** 12px ink-500 meta line. */
  meta?: ReactNode;
}

/** Card with a titled header, an action link, and rows led by a 32px platform tile. */
export default function ListCard({
  title,
  action,
  rows,
}: {
  title: string;
  action?: { label: string; href: string };
  rows: ListRow[];
}) {
  return (
    <Card padded={false} className={styles.list}>
      <div className={styles.listHead}>
        <span className={styles.listTitle}>{title}</span>
        {action && (
          <Link href={action.href} className={styles.listAction}>
            {action.label}
          </Link>
        )}
      </div>
      {rows.map((r) => (
        <div key={r.key} className={styles.listRow}>
          <PlatformIcon platform={r.platform} size={32} />
          <div className={styles.listBody}>
            <div className={styles.primary}>{r.primary}</div>
            {r.meta && <div className={styles.meta}>{r.meta}</div>}
          </div>
        </div>
      ))}
    </Card>
  );
}
