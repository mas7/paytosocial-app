'use client';

import { useState, type KeyboardEvent, type ReactNode } from 'react';

import Field from './Field';
import styles from './forms.module.css';

/** Chip list + text input. Enter or comma adds a tag, Backspace on an empty input removes the last one. */
export default function TagInput({
  label,
  helper,
  values,
  onChange,
  placeholder = 'Add a tag…',
  disabled,
}: {
  label?: ReactNode;
  helper?: ReactNode;
  values: string[];
  onChange: (values: string[]) => void;
  placeholder?: string;
  disabled?: boolean;
}) {
  const [draft, setDraft] = useState('');

  const commit = () => {
    const tag = draft.trim().replace(/^#/, '').toLowerCase();
    setDraft('');
    if (tag && !values.includes(tag)) onChange([...values, tag]);
  };

  const onKeyDown = (e: KeyboardEvent<HTMLInputElement>) => {
    if (e.key === 'Enter' || e.key === ',') {
      e.preventDefault();
      commit();
    } else if (e.key === 'Backspace' && !draft && values.length) {
      onChange(values.slice(0, -1));
    }
  };

  return (
    <Field label={label} helper={helper} disabled={disabled}>
      <input
        value={draft}
        placeholder={placeholder}
        disabled={disabled}
        onChange={(e) => setDraft(e.target.value)}
        onKeyDown={onKeyDown}
        onBlur={commit}
        className={styles.control}
      />
      {values.length > 0 && (
        <span className={styles.chips}>
          {values.map((v) => (
            <span key={v} className={styles.chip}>
              #{v}
              <button
                type="button"
                aria-label={`Remove ${v}`}
                disabled={disabled}
                onClick={() => onChange(values.filter((x) => x !== v))}
                className={styles.chipRemove}
              >
                ×
              </button>
            </span>
          ))}
        </span>
      )}
    </Field>
  );
}
