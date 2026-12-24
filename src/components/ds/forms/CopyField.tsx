'use client';

import type { ReactNode } from 'react';

import Field from './Field';
import styles from './forms.module.css';
import { useCopy } from './useCopy';

interface Props {
  label?: ReactNode;
  /** Text written to the clipboard. */
  value: string;
  /** What is shown, if different from `value` (e.g. a masked secret). */
  display?: string;
  helper?: ReactNode;
}

/** Read-only mono value with a Copy button that reads "Copied" for 1.6s. */
export default function CopyField({ label, value, display, helper }: Props) {
  const { copied, copy } = useCopy(value);
  return (
    <Field as="div" label={label} helper={helper}>
      <span className={styles.copy}>
        <code className={styles.copyValue}>
          <span>{display ?? value}</span>
        </code>
        <button type="button" onClick={copy} className={[styles.copyBtn, copied ? styles.copied : ''].join(' ')}>
          {copied ? 'Copied' : 'Copy'}
        </button>
      </span>
    </Field>
  );
}
