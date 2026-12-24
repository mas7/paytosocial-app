import type { ReactNode } from 'react';

import styles from './ds.module.css';

export type PostStatus = 'draft' | 'scheduled' | 'publishing' | 'published' | 'failed';
/** A post that went live on some accounts but not others, and one account whose outcome is unknown. */
export type ChipStatus = PostStatus | 'partial' | 'review';

const STATUS: Record<ChipStatus, { cls: string; label: string }> = {
  draft: { cls: styles.chipDraft, label: 'Draft' },
  scheduled: { cls: styles.chipScheduled, label: 'Scheduled' },
  publishing: { cls: styles.chipPublishing, label: 'Publishing' },
  published: { cls: styles.chipPublished, label: 'Published' },
  failed: { cls: styles.chipFailed, label: 'Failed' },
  partial: { cls: styles.chipPublishing, label: 'Partly published' },
  review: { cls: styles.chipFailed, label: 'Needs review' },
};

/**
 * Post status pill with a dot (publishing shows a spinner instead).
 * Pass `href` to make a published chip link to the live post; `title` for the failure reason tooltip.
 */
export default function StatusChip({
  status,
  children,
  href,
  title,
}: {
  status: ChipStatus;
  /** Override the label, e.g. "Scheduled · Sep 12, 09:00" or "Failed · Reconnect". */
  children?: ReactNode;
  href?: string;
  title?: string;
}) {
  const s = STATUS[status];
  const inner = (
    <>
      {status === 'publishing' ? (
        <span className={styles.spinner} style={{ width: 10, height: 10 }} aria-hidden="true" />
      ) : (
        <span className={styles.chipDot} aria-hidden="true" />
      )}
      {children ?? s.label}
    </>
  );
  const cn = `${styles.chip} ${s.cls}`;
  return href ? (
    <a href={href} className={cn} title={title} target="_blank" rel="noreferrer">
      {inner}
    </a>
  ) : (
    <span className={cn} title={title}>
      {inner}
    </span>
  );
}
