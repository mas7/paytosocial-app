import type { PlatformKey } from '@/components/sections/hero-plan/platforms';

import PlatformIcon from './PlatformIcon';
import styles from './data.module.css';

export type AccountHealth = 'ok' | 'warn' | 'down';

/** Connected-account health card: healthy (dot), token expiring (amber), disconnected (red + Reconnect). */
export default function AccountCard({
  platform,
  handle,
  health = 'ok',
  message,
  onReconnect,
}: {
  platform: PlatformKey;
  handle: string;
  health?: AccountHealth;
  /** Health line; defaults to "Healthy" / "Disconnected". */
  message?: string;
  onReconnect?: () => void;
}) {
  const cn = [
    styles.account,
    health === 'warn' ? styles.accountWarn : '',
    health === 'down' ? styles.accountDown : '',
  ]
    .filter(Boolean)
    .join(' ');
  return (
    <div className={cn}>
      <PlatformIcon platform={platform} size={36} dim={health === 'down'} />
      <div className={styles.listBody}>
        <div className={styles.primary}>{handle}</div>
        <div className={styles.health}>
          {message ?? (health === 'down' ? 'Disconnected' : 'Healthy')}
        </div>
      </div>
      {health === 'down' && onReconnect && (
        <button
          type="button"
          className={`${styles.smBtn} ${styles.smPrimary}`}
          onClick={onReconnect}
        >
          Reconnect
        </button>
      )}
    </div>
  );
}
