'use client';

import type { ReactNode, TextareaHTMLAttributes } from 'react';

import Field from './Field';
import styles from './forms.module.css';

interface Props extends TextareaHTMLAttributes<HTMLTextAreaElement> {
  label?: ReactNode;
  helper?: ReactNode;
  error?: ReactNode;
  /** Per-platform counters rendered mono on the helper line: `{ label: 'X', max: 280 }`. Red when over. */
  limits?: { label: string; max: number }[];
  value: string;
}

/** Multi-line input (10px 12px, 1.55 line height, vertical resize) with optional per-platform counters. */
export default function Textarea({ label, helper, error, limits, value, disabled, className, ...rest }: Props) {
  const len = value.length;
  const counters = limits?.length ? (
    <span className={styles.counterRow}>
      <span>{helper}</span>
      <span className={styles.counters}>
        {limits.map((l) => (
          <span key={l.label} className={len > l.max ? styles.over : ''}>
            {l.label} {len}/{l.max}
          </span>
        ))}
      </span>
    </span>
  ) : (
    helper
  );
  return (
    <Field label={label} helper={counters} error={error} disabled={disabled} className={className}>
      <textarea
        {...rest}
        value={value}
        disabled={disabled}
        aria-invalid={!!error || undefined}
        className={[styles.control, styles.textarea, error ? styles.invalid : ''].filter(Boolean).join(' ')}
      />
    </Field>
  );
}
