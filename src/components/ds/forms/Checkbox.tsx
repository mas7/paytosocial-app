'use client';

import { useEffect, useRef, type InputHTMLAttributes, type ReactNode } from 'react';

import styles from './forms.module.css';

interface Props extends Omit<InputHTMLAttributes<HTMLInputElement>, 'type'> {
  /** Shows the dash instead of the tick (e.g. "some rows selected"). */
  indeterminate?: boolean;
  children?: ReactNode;
}

/** 16px checkbox (radius 4) with label; native input kept for keyboard/a11y. */
export default function Checkbox({ indeterminate, disabled, children, className, ...rest }: Props) {
  const ref = useRef<HTMLInputElement>(null);
  useEffect(() => {
    if (ref.current) ref.current.indeterminate = !!indeterminate;
  }, [indeterminate]);
  return (
    <label className={[styles.check, disabled ? styles.disabled : '', className ?? ''].filter(Boolean).join(' ')}>
      <input {...rest} ref={ref} type="checkbox" disabled={disabled} className={styles.srOnly} />
      <span className={styles.box} aria-hidden="true">
        {indeterminate ? (
          <svg width="10" height="10" viewBox="0 0 10 10">
            <path d="M2 5.5h6" stroke="currentColor" strokeWidth="1.8" />
          </svg>
        ) : (
          <svg width="10" height="10" viewBox="0 0 10 10" fill="none" stroke="currentColor" strokeWidth="1.8">
            <path d="M2 5l2.2 2.2L8 3" />
          </svg>
        )}
      </span>
      {children}
    </label>
  );
}
