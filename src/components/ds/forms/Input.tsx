'use client';

import type { InputHTMLAttributes, ReactNode } from 'react';

import Field from './Field';
import styles from './forms.module.css';

interface Props extends Omit<InputHTMLAttributes<HTMLInputElement>, 'prefix'> {
  label?: ReactNode;
  helper?: ReactNode;
  /** Error message; turns the border red with the red ring. */
  error?: ReactNode;
  /** Mono prefix box inside the border, e.g. "paytosocial.com/". */
  prefix?: ReactNode;
  /** Mono value (slugs, keys, numbers). */
  mono?: boolean;
}

/** Text input, 36px. States: hover, focus ring, error, disabled, prefix group. */
export default function Input({ label, helper, error, prefix, mono, disabled, className, ...rest }: Props) {
  const invalid = error ? styles.invalid : '';
  const input = prefix ? (
    <span className={[styles.control, styles.group, invalid, disabled ? styles.disabled : '', mono ? styles.mono : ''].join(' ')}>
      <span className={styles.prefix}>{prefix}</span>
      <input {...rest} disabled={disabled} aria-invalid={!!error || undefined} className={styles.groupInput} />
    </span>
  ) : (
    <input
      {...rest}
      disabled={disabled}
      aria-invalid={!!error || undefined}
      className={[styles.control, invalid, mono ? styles.mono : ''].filter(Boolean).join(' ')}
    />
  );
  return (
    <Field label={label} helper={helper} error={error} disabled={disabled} className={className}>
      {input}
    </Field>
  );
}
