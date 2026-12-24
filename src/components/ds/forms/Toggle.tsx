'use client';

import type { ReactNode } from 'react';

import styles from './forms.module.css';

interface Props {
  checked: boolean;
  onChange?: (checked: boolean) => void;
  disabled?: boolean;
  children?: ReactNode;
  className?: string;
  /** Names the switch when its label is not inside it. */
  'aria-label'?: string;
}

/** 36×20 switch, 16px knob, 150ms. Renders a `role="switch"` button so Space/Enter toggle it. */
export default function Toggle({ checked, onChange, disabled, children, className, 'aria-label': ariaLabel }: Props) {
  return (
    <label className={[styles.switch, disabled ? styles.disabled : '', className ?? ''].filter(Boolean).join(' ')}>
      <button
        type="button"
        role="switch"
        aria-checked={checked}
        aria-label={ariaLabel}
        disabled={disabled}
        onClick={() => onChange?.(!checked)}
        className={styles.track}
      >
        <span className={styles.knob} aria-hidden="true" />
      </button>
      {children}
    </label>
  );
}
