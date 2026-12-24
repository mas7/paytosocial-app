import {
  PLATFORM_COLORS,
  type PlatformKey,
  platformLogo,
} from '@/components/sections/hero-plan/platforms';

import styles from './data.module.css';

export type AvatarSize = 24 | 28 | 32 | 40;
const FONT: Record<AvatarSize, number> = { 24: 10, 28: 10, 32: 12, 40: 14 };

export interface AvatarProps {
  /** Initials fallback shown on brand-50 when there is no photo. */
  initials?: string;
  /** Photo URL. */
  src?: string;
  name?: string;
  size?: AvatarSize;
  /** 18px platform badge with a 2px white ring at the bottom-right. */
  platform?: PlatformKey;
  className?: string;
}

/** Round avatar: initials on brand-50, or a photo; optional platform badge. */
export default function Avatar({
  initials,
  src,
  name,
  size = 32,
  platform,
  className,
}: AvatarProps) {
  return (
    <span
      className={[styles.avatar, className ?? ''].filter(Boolean).join(' ')}
      style={{
        ['--sz' as string]: `${size}px`,
        fontSize: FONT[size],
        backgroundImage: src ? `url(${src})` : undefined,
      }}
      role="img"
      aria-label={name ?? initials}
    >
      {!src && initials}
      {platform && (
        <span className={styles.avatarBadge} style={{ background: PLATFORM_COLORS[platform] }}>
          {platformLogo(platform, undefined, 9)}
        </span>
      )}
    </span>
  );
}

/** Overlapping 28px avatars (−8px) with a "+N" tail. */
export function AvatarStack({
  avatars,
  more,
  size = 28,
}: {
  avatars: AvatarProps[];
  more?: number;
  size?: AvatarSize;
}) {
  return (
    <span className={styles.stack}>
      {avatars.map((a, i) => (
        <Avatar key={i} {...a} size={size} />
      ))}
      {more ? (
        <span
          className={`${styles.avatar} ${styles.stackMore}`}
          style={{ ['--sz' as string]: `${size}px`, fontSize: FONT[size] }}
        >
          +{more}
        </span>
      ) : null}
    </span>
  );
}
