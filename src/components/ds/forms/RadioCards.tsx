'use client';

import { useId, type ReactNode } from 'react';

import styles from './forms.module.css';

export interface RadioCardOption {
  value: string;
  label: ReactNode;
  sub?: ReactNode;
  disabled?: boolean;
}

interface Props {
  options: RadioCardOption[];
  value: string | null;
  onChange: (value: string) => void;
  /** Radio group name; auto-generated when omitted. */
  name?: string;
  className?: string;
}

/** Radio cards for 2–3 weighty choices (label + sub). Selected: brand border on brand-50. */
export default function RadioCards({ options, value, onChange, name, className }: Props) {
  const id = useId();
  return (
    <div role="radiogroup" className={[styles.radioGroup, className ?? ''].join(' ')}>
      {options.map((o) => (
        <label key={o.value} className={styles.radio}>
          <input
            type="radio"
            name={name ?? id}
            value={o.value}
            checked={value === o.value}
            disabled={o.disabled}
            onChange={() => onChange(o.value)}
            className={styles.srOnly}
          />
          <span className={styles.card}>
            <span className={styles.dot} aria-hidden="true" />
            <span className={styles.radioText}>
              <span className={styles.radioLabel}>{o.label}</span>
              {o.sub && <span className={styles.sub}>{o.sub}</span>}
            </span>
          </span>
        </label>
      ))}
    </div>
  );
}
