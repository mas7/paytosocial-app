import type { ReactNode } from 'react';

import styles from './forms.module.css';

export interface FieldProps {
  /** 13/500 label above the control. */
  label?: ReactNode;
  /** 12px ink-500 line under the control. */
  helper?: ReactNode;
  /** 12px red line with the info icon; replaces `helper` when set. */
  error?: ReactNode;
  disabled?: boolean;
  /** `label` (default) wraps the control for implicit association; use `div` around composite controls. */
  as?: 'label' | 'div';
  /** id for the label text (pair with `aria-labelledby` when `as="div"`). */
  labelId?: string;
  className?: string;
  children: ReactNode;
}

export const ErrorIcon = () => (
  <svg width="12" height="12" viewBox="0 0 16 16" fill="none" stroke="currentColor" strokeWidth="1.6" aria-hidden="true">
    <circle cx="8" cy="8" r="6.5" />
    <path d="M8 5v3.5M8 11h.01" />
  </svg>
);

/** Label · control · helper/error stack (gap 6). Used by Input, Textarea and Dropdown. */
export default function Field({ label, helper, error, disabled, as: Tag = 'label', labelId, className, children }: FieldProps) {
  const cn = [styles.field, disabled ? styles.fieldDisabled : '', className ?? ''].filter(Boolean).join(' ');
  return (
    <Tag className={cn}>
      {label && (
        <span id={labelId} className={styles.label}>
          {label}
        </span>
      )}
      {children}
      {error ? (
        <span className={styles.errorText} role="alert">
          <ErrorIcon />
          {error}
        </span>
      ) : (
        helper && <span className={styles.helper}>{helper}</span>
      )}
    </Tag>
  );
}
