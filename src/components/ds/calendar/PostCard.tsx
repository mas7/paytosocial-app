'use client';

import {
  PLATFORM_COLORS,
  PLATFORM_NAMES,
  platformLogo,
} from '@/components/sections/hero-plan/platforms';

import Button from '../Button';
import StatusChip from '../StatusChip';
import styles from './calendar.module.css';
import { type CalendarPost, fmtWhen } from './types';

const STATUS_COLOR: Record<CalendarPost['status'], string> = {
  draft: 'var(--ink-500)',
  scheduled: 'var(--brand-600)',
  publishing: 'var(--warning)',
  published: 'var(--success)',
  failed: 'var(--danger)',
};

const STATUS_LABEL: Record<CalendarPost['status'], string> = {
  draft: 'Draft',
  scheduled: 'Scheduled',
  publishing: 'Publishing',
  published: 'Published',
  failed: 'Failed',
};

interface Props {
  post: CalendarPost;
  /** Single-line agenda / mobile row: thumb · title · account + time · status chip. */
  compact?: boolean;
  /** Makes the card clickable (hover lift). */
  onClick?: (id: CalendarPost['id']) => void;
  onRetry?: (id: CalendarPost['id']) => void;
  onEdit?: (id: CalendarPost['id']) => void;
}

/** Post card: media on top, account + status, body, mono when + charge. Failed cards carry the inline error and Retry / Edit. */
export default function PostCard({ post, compact, onClick, onRetry, onEdit }: Props) {
  const bg = PLATFORM_COLORS[post.platform];
  const click = onClick ? () => onClick(post.id) : undefined;

  if (compact) {
    return (
      <div
        className={`${styles.card} ${styles.row} ${onClick ? styles.cardClickable : ''}`}
        onClick={click}
      >
        {post.imageUrl && (
          <div className={styles.rowThumb} style={{ backgroundImage: `url(${post.imageUrl})` }} />
        )}
        <div className={styles.rowMain}>
          <div className={styles.rowTitle}>{post.title}</div>
          <div className={styles.rowSub}>
            <span
              className={styles.avatarXs}
              style={{ background: bg }}
              aria-label={PLATFORM_NAMES[post.platform]}
            >
              {platformLogo(post.platform, undefined, 8)}
            </span>
            {post.account} · <span className={styles.mono}>{post.time}</span>
          </div>
        </div>
        <StatusChip status={post.status} />
      </div>
    );
  }

  const failed = post.status === 'failed';
  const cn = [styles.card, onClick ? styles.cardClickable : '', failed ? styles.cardFailed : '']
    .filter(Boolean)
    .join(' ');
  const body = <div className={styles.body}>{post.body ?? post.title}</div>;

  return (
    <div className={cn} onClick={click}>
      {post.imageUrl && !failed && (
        <div className={styles.cardMedia} style={{ backgroundImage: `url(${post.imageUrl})` }} />
      )}
      <div className={styles.cardBody}>
        <div className={styles.cardHead}>
          <span className={styles.cardAccount}>
            <span
              className={styles.avatarSm}
              style={{ background: bg }}
              aria-label={PLATFORM_NAMES[post.platform]}
            >
              {platformLogo(post.platform, undefined, 11)}
            </span>
            {post.account}
          </span>
          <span className={styles.cardStatus} style={{ color: STATUS_COLOR[post.status] }}>
            <i aria-hidden="true" />
            {STATUS_LABEL[post.status]}
          </span>
        </div>
        {failed && post.imageUrl ? (
          <div className={styles.cardRow}>
            <div className={styles.thumb} style={{ backgroundImage: `url(${post.imageUrl})` }} />
            {body}
          </div>
        ) : (
          body
        )}
        {failed && post.error && (
          <div className={styles.errorBox}>
            {post.error}
          </div>
        )}
        {failed ? (
          <div className={styles.actions} onClick={(e) => e.stopPropagation()}>
            <Button size="sm" className={styles.act} onClick={() => onRetry?.(post.id)}>
              Retry
            </Button>
            <Button
              size="sm"
              variant="secondary"
              className={styles.act}
              onClick={() => onEdit?.(post.id)}
            >
              Edit
            </Button>
          </div>
        ) : (
          <div className={styles.cardFoot}>
            <span className={styles.mono}>{fmtWhen(post)}</span>
          </div>
        )}
      </div>
    </div>
  );
}
