import {
  PLATFORM_COLORS,
  type PlatformKey,
  platformLogo,
} from '@/components/sections/hero-plan/platforms';

import styles from './charts.module.css';

/** 16px platform square in its brand colour, for legends and per-platform rows. */
export default function PlatformMark({
  platform,
  size = 16,
}: {
  platform: PlatformKey;
  size?: number;
}) {
  return (
    <span
      className={styles.mark}
      style={{ width: size, height: size, background: PLATFORM_COLORS[platform] }}
      aria-hidden="true"
    >
      {platformLogo(platform, undefined, size * 0.6)}
    </span>
  );
}
