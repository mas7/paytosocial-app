'use client';

import styles from './overlays.module.css';

export interface TabItem<V extends string = string> {
  value: V;
  label: string;
  /** Optional mono count shown after the label. */
  count?: number;
}

/** Underline tabs, 40px, for page sections. Active: ink-900 + 2px brand underline. */
export default function Tabs<V extends string>({
  items,
  value,
  onChange,
  'aria-label': ariaLabel,
}: {
  items: TabItem<V>[];
  value: V;
  onChange: (value: V) => void;
  'aria-label'?: string;
}) {
  return (
    <div className={styles.tabs} role="tablist" aria-label={ariaLabel}>
      {items.map((t) => {
        const active = t.value === value;
        return (
          <button
            key={t.value}
            type="button"
            role="tab"
            aria-selected={active}
            className={`${styles.tab} ${active ? styles.tabActive : ''}`}
            onClick={() => onChange(t.value)}
          >
            {t.label}
            {t.count !== undefined && <span className={styles.tabCount}>{t.count}</span>}
          </button>
        );
      })}
    </div>
  );
}
