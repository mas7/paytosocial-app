import type { HTMLAttributes } from 'react';

import type { PostStatus } from '@/components/ds/StatusChip';
import { PLATFORM_COLORS, type PlatformKey } from '@/components/sections/hero-plan/platforms';

import styles from './data.module.css';

const SHAPE: Record<PostStatus, string> = {
  published: styles.calPublished,
  publishing: styles.calPublished,
  scheduled: '',
  draft: styles.calDraft,
  failed: styles.calFailed,
};

interface Props extends HTMLAttributes<HTMLSpanElement> {
  platform: PlatformKey;
  /** Colour = platform. Shape = status: solid published, outline scheduled, dashed draft, struck failed. */
  status: PostStatus;
  /** Leading mono time, e.g. "09:00". */
  time?: string;
  title: string;
}

/** Calendar cell chip (max 180px, ellipsised). Spread `draggable`/`onDragStart` etc. straight through. */
export default function CalendarChip({
  platform,
  status,
  time,
  title,
  className,
  style,
  ...rest
}: Props) {
  const solidDark = status === 'published' && platform === 'sc';
  const cn = [
    styles.calChip,
    SHAPE[status],
    solidDark ? styles.calPublishedDark : '',
    className ?? '',
  ]
    .filter(Boolean)
    .join(' ');
  return (
    <span
      {...rest}
      className={cn}
      style={{ ['--c' as string]: PLATFORM_COLORS[platform], ...style }}
      title={title}
    >
      {time && <span className={styles.calTime}>{time}</span>}
      {title}
    </span>
  );
}

/** "+N more" overflow chip for a calendar cell. */
export function MoreChip({ count, ...rest }: { count: number } & HTMLAttributes<HTMLSpanElement>) {
  return (
    <span {...rest} className={styles.moreChip}>
      +{count} more
    </span>
  );
}
