'use client';

import type { ReactNode } from 'react';

import styles from './pickers.module.css';

export interface QuickTime {
  value: string;
  label: string;
  icon?: ReactNode;
}

interface Props {
  options: QuickTime[];
  value?: string | null;
  onChange: (value: string) => void;
  /** Leading 11px label; defaults to "Quick". */
  label?: string;
}

/** Row of 26px pill shortcuts ("Now", "Best time 09:00", "Tomorrow 9am"). */
export default function QuickTimes({ options, value, onChange, label = 'Quick' }: Props) {
  return (
    <div className={styles.qt} role="group" aria-label={label}>
      <span className={styles.qtLabel}>{label}</span>
      {options.map((q) => (
        <button
          key={q.value}
          type="button"
          className={`${styles.qtPill} ${q.value === value ? styles.qtOn : ''}`}
          aria-pressed={q.value === value}
          onClick={() => onChange(q.value)}
        >
          {q.icon}
          {q.label}
        </button>
      ))}
    </div>
  );
}
