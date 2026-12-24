'use client';

import styles from './overlays.module.css';

/** Segmented control (30px pills in a surface-100 tray) for time period / month-week. `mono` for 7D/30D/90D labels. */
export default function Segmented<V extends string>({
  items,
  value,
  onChange,
  mono,
  'aria-label': ariaLabel,
}: {
  items: { value: V; label: string }[];
  value: V;
  onChange: (value: V) => void;
  mono?: boolean;
  'aria-label'?: string;
}) {
  return (
    <div className={styles.segmented} role="radiogroup" aria-label={ariaLabel}>
      {items.map((s) => {
        const active = s.value === value;
        return (
          <button
            key={s.value}
            type="button"
            role="radio"
            aria-checked={active}
            className={[styles.seg, active ? styles.segActive : '', mono ? styles.segMono : ''].filter(Boolean).join(' ')}
            onClick={() => onChange(s.value)}
          >
            {s.label}
          </button>
        );
      })}
    </div>
  );
}
