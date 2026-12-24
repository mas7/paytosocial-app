'use client';

import type { ChangeEvent, ReactNode } from 'react';
import { useId } from 'react';

import Field from './Field';
import styles from './forms.module.css';

interface Props {
  label: ReactNode;
  value: number;
  min: number;
  max: number;
  onChange: (value: number) => void;
  id?: string;
  helper?: ReactNode;
  error?: ReactNode;
  disabled?: boolean;
}

const clamp = (value: number, min: number, max: number) => Math.min(max, Math.max(min, value));

export default function NumberInput({
  label,
  value,
  min,
  max,
  onChange,
  id,
  helper,
  error,
  disabled,
}: Props) {
  const generatedId = useId();
  const inputId = id ?? generatedId;
  const labelId = `${inputId}-label`;
  const update = (next: number) => {
    const bounded = clamp(next, min, max);
    if (bounded !== value) onChange(bounded);
  };
  const handleInput = (event: ChangeEvent<HTMLInputElement>) => {
    const next = event.currentTarget.valueAsNumber;
    if (!Number.isNaN(next)) update(next);
  };

  return (
    <Field
      as="div"
      label={label}
      labelId={labelId}
      helper={helper}
      error={error}
      disabled={disabled}
    >
      <div className={`${styles.numberControl} ${error ? styles.invalid : ''}`}>
        <button
          type="button"
          className={styles.numberButton}
          aria-label={`Decrease ${String(label)}`}
          disabled={disabled || value <= min}
          onClick={() => update(value - 1)}
        >
          −
        </button>
        <input
          id={inputId}
          type="number"
          className={styles.numberInput}
          aria-labelledby={labelId}
          aria-invalid={!!error || undefined}
          value={value}
          min={min}
          max={max}
          disabled={disabled}
          onChange={handleInput}
        />
        <button
          type="button"
          className={styles.numberButton}
          aria-label={`Increase ${String(label)}`}
          disabled={disabled || value >= max}
          onClick={() => update(value + 1)}
        >
          +
        </button>
      </div>
    </Field>
  );
}
