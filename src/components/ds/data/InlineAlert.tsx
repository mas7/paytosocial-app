import type { ReactNode } from 'react';

import styles from './data.module.css';

type Tone = 'blocking' | 'danger' | 'warning' | 'info' | 'success';

const TONE: Record<Tone, { cls: string; glyph: string; role: 'alert' | 'status' }> = {
  blocking: { cls: styles.alertBlocking, glyph: '', role: 'alert' },
  danger: { cls: styles.alertDanger, glyph: '!', role: 'alert' },
  warning: { cls: styles.alertWarning, glyph: '!', role: 'alert' },
  info: { cls: styles.alertInfo, glyph: 'i', role: 'status' },
  success: { cls: styles.alertSuccess, glyph: '✓', role: 'status' },
};

/** Inline alert with the 18px round icon; `<b>` inside children renders bold. */
export default function InlineAlert({
  tone,
  children,
  action,
}: {
  tone: Tone;
  children: ReactNode;
  /** Optional outline button on the right, coloured by tone. */
  action?: { label: string; onClick?: () => void };
}) {
  const t = TONE[tone];
  return (
    <div className={`${styles.alert} ${t.cls}`} role={t.role}>
      <span className={styles.alertIcon} aria-hidden="true">
        {t.glyph}
      </span>
      <span className={styles.alertBody}>{children}</span>
      {action && (
        <button type="button" className={styles.alertBtn} onClick={action.onClick}>
          {action.label}
        </button>
      )}
    </div>
  );
}
