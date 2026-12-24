'use client';

import type { CSSProperties, DragEvent, KeyboardEvent, MouseEvent } from 'react';

import { PLATFORM_COLORS, platformLogo } from '@/components/sections/hero-plan/platforms';

import styles from './calendar.module.css';
import type { CalendarPost } from './types';

/** Chip text/border colour: platform colour, except Snapchat yellow → ink. Icon keeps the true platform colour. */
export function chipVars(platform: CalendarPost['platform']) {
  const c = PLATFORM_COLORS[platform];
  return { '--pc': c === '#FFFC00' ? 'var(--ink-900)' : c, '--pi': c } as CSSProperties;
}

/** Trailing mark: spinner while publishing, ! on failure, ✓ published. */
function Trailing({ status }: { status: CalendarPost['status'] }) {
  if (status === 'publishing') return <span className={styles.chipSpin} aria-label="Publishing" />;
  if (status === 'failed') return <span className={styles.chipTrail}>!</span>;
  if (status === 'published') return <span className={styles.chipTrail}>✓</span>;
  return null;
}

interface Props {
  post: CalendarPost;
  /** month (22px, default) · week (50px block placed by time) · row ("+N more" list, 26px) */
  variant?: 'month' | 'week' | 'row';
  draggable?: boolean;
  dragging?: boolean;
  onClick?: (id: CalendarPost['id']) => void;
  onDragStart?: (id: CalendarPost['id']) => void;
  onDragEnd?: () => void;
  /** Week variant: px offset from the top of the column. */
  top?: number;
}

/** Calendar chip. Colour = platform, shape = status (solid published · outline scheduled · dashed draft · red failed). */
export default function CalendarChip({
  post,
  variant = 'month',
  draggable,
  dragging,
  onClick,
  onDragStart,
  onDragEnd,
  top,
}: Props) {
  const cn = [
    styles.chip,
    styles[post.status],
    variant === 'week' ? styles.chipWeek : variant === 'row' ? styles.chipRow : '',
    draggable ? styles.draggable : '',
    dragging ? styles.dragging : '',
  ]
    .filter(Boolean)
    .join(' ');
  const click = (e: MouseEvent) => {
    e.stopPropagation();
    onClick?.(post.id);
  };
  const key = (e: KeyboardEvent) => {
    if (e.key === 'Enter' || e.key === ' ') {
      e.preventDefault();
      onClick?.(post.id);
    }
  };
  const start = (e: DragEvent) => {
    e.dataTransfer.effectAllowed = 'move';
    onDragStart?.(post.id);
  };
  const icon = <span className={styles.chipIcon}>{platformLogo(post.platform, undefined, 9)}</span>;
  return (
    <div
      role="button"
      tabIndex={0}
      title={post.title}
      className={cn}
      style={{ ...chipVars(post.platform), ...(top !== undefined ? { top } : {}) }}
      draggable={draggable || undefined}
      onDragStart={draggable ? start : undefined}
      onDragEnd={draggable ? onDragEnd : undefined}
      onClick={click}
      onKeyDown={key}
    >
      {variant === 'week' ? (
        <>
          <div className={styles.chipWeekTop}>
            {icon}
            <span className={styles.chipTime}>{post.time}</span>
          </div>
          <div className={styles.chipTitle}>{post.title}</div>
        </>
      ) : (
        <>
          {icon}
          <span className={styles.chipTime}>{post.time}</span>
          <span className={styles.chipTitle}>{post.title}</span>
          <Trailing status={post.status} />
        </>
      )}
    </div>
  );
}
