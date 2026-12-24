'use client';

import type { ChangeEvent, ReactNode } from 'react';
import { useState } from 'react';

import Field from './Field';
import styles from './forms.module.css';

interface Props {
  id: string;
  label?: ReactNode;
  value: string;
  onChange: (event: ChangeEvent<HTMLInputElement>) => void;
  placeholder?: string;
  autoComplete?: 'current-password' | 'new-password';
  helper?: ReactNode;
  error?: ReactNode;
  required?: boolean;
  minLength?: number;
  disabled?: boolean;
}

export default function PasswordInput({
  id,
  label,
  value,
  onChange,
  placeholder,
  autoComplete,
  helper,
  error,
  required,
  minLength,
  disabled,
}: Props) {
  const [visible, setVisible] = useState(false);
  const labelId = `${id}-label`;

  return (
    <Field
      as="div"
      label={label}
      labelId={label ? labelId : undefined}
      helper={helper}
      error={error}
      disabled={disabled}
    >
      <div className={`${styles.passwordControl} ${error ? styles.invalid : ''}`}>
        <input
          id={id}
          type={visible ? 'text' : 'password'}
          className={styles.passwordInput}
          aria-labelledby={label ? labelId : undefined}
          aria-invalid={!!error || undefined}
          value={value}
          onChange={onChange}
          placeholder={placeholder}
          autoComplete={autoComplete}
          required={required}
          minLength={minLength}
          disabled={disabled}
        />
        <button
          type="button"
          className={styles.passwordToggle}
          aria-label={`${visible ? 'Hide' : 'Show'} password`}
          disabled={disabled}
          onClick={() => setVisible((current) => !current)}
        >
          {visible ? 'Hide' : 'Show'}
        </button>
      </div>
    </Field>
  );
}
