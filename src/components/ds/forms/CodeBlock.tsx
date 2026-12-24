'use client';

import { useState } from 'react';

import styles from './forms.module.css';
import { useCopy } from './useCopy';

interface Props {
  /** One tab per language/variant; the active tab's code is what Copy copies. */
  tabs: { label: string; code: string }[];
  className?: string;
}

/** Dark code block (ink-900) with tabs and a Copy button; mono 12.5/1.6. */
export default function CodeBlock({ tabs, className }: Props) {
  const [active, setActive] = useState(0);
  const tab = tabs[active] ?? tabs[0];
  const { copied, copy } = useCopy(tab?.code ?? '');
  return (
    <div className={[styles.code, className ?? ''].join(' ')}>
      <div className={styles.codeBar} role="tablist">
        {tabs.map((t, i) => (
          <button
            key={t.label}
            type="button"
            role="tab"
            aria-selected={i === active}
            onClick={() => setActive(i)}
            className={[styles.codeTab, i === active ? styles.active : ''].join(' ')}
          >
            {t.label}
          </button>
        ))}
        <button type="button" onClick={copy} className={styles.codeCopy}>
          {copied ? 'Copied' : 'Copy'}
        </button>
      </div>
      <pre className={styles.codeBody}>{tab?.code}</pre>
    </div>
  );
}
