import { useId } from 'react';

import { PLATFORM_NAMES, type PlatformKey, platformCircle, platformMark } from '@/components/sections/hero-plan/platforms';

import styles from './data.module.css';

/**
 * The platform's official mark, in its own shape and brand colours: Facebook and Pinterest round, LinkedIn square,
 * YouTube its play button, and X, Threads, TikTok, Snapchat and Instagram on their app tile.
 */
export default function PlatformIcon({
  platform,
  size = 24,
  dim,
  round,
  className,
}: {
  platform: PlatformKey;
  /** Mark size in px. */
  size?: 16 | 20 | 24 | 32 | 36 | 40;
  /** 50% opacity (disconnected accounts). */
  dim?: boolean;
  /** Every network as a circle in its brand colour (stacked channel lists). */
  round?: boolean;
  className?: string;
}) {
  const id = useId();
  return (
    <span
      className={[styles.pIcon, dim ? styles.pDim : '', className ?? ''].filter(Boolean).join(' ')}
      style={{ width: size, height: size }}
      title={PLATFORM_NAMES[platform]}
      aria-label={PLATFORM_NAMES[platform]}
      role="img"
    >
      {round ? platformCircle(platform, id) : platformMark(platform, id)}
    </span>
  );
}
