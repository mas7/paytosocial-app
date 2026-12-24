import type { ReactNode } from 'react';

import Card from '@/components/ds/Card';

import styles from './data.module.css';

/** Centred empty state: 48px icon tile, 17px title, 14px description, actions row. */
export default function EmptyState({
  icon,
  title,
  description,
  actions,
  bare,
}: {
  icon?: ReactNode;
  title: string;
  description?: ReactNode;
  actions?: ReactNode;
  /** Render without the card frame (inside another container). */
  bare?: boolean;
}) {
  const body = (
    <>
      {icon && <span className={styles.emptyIcon}>{icon}</span>}
      <div className={styles.emptyTitle}>{title}</div>
      {description && <div className={styles.emptyBody}>{description}</div>}
      {actions && <div className={styles.emptyActions}>{actions}</div>}
    </>
  );
  return bare ? (
    <div className={styles.empty}>{body}</div>
  ) : (
    <Card padded={false} className={styles.empty}>
      {body}
    </Card>
  );
}
