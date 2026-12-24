import type { ReactNode } from 'react';

import styles from './ds.module.css';

type Tone = 'neutral' | 'brand' | 'success' | 'warning' | 'danger' | 'info';

const TONE: Record<Tone, string> = {
  neutral: '',
  brand: styles.badgeBrand,
  success: styles.badgeSuccess,
  warning: styles.badgeWarning,
  danger: styles.badgeDanger,
  info: styles.badgeInfo,
};

/**
 * Label badge (12/500, 3px 8px, radius 6).
 * `mono` renders the dark uppercase stamp ("DEFAULT"); `outline` the hairline variant ("Read only", with icon).
 */
export default function Badge({
  tone = 'neutral',
  mono,
  outline,
  icon,
  children,
}: {
  tone?: Tone;
  mono?: boolean;
  outline?: boolean;
  icon?: ReactNode;
  children: ReactNode;
}) {
  const cn = [styles.badge, TONE[tone], mono ? styles.badgeMono : '', outline ? styles.badgeOutline : '']
    .filter(Boolean)
    .join(' ');
  return (
    <span className={cn}>
      {icon}
      {children}
    </span>
  );
}
