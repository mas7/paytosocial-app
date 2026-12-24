'use client';

import { useId, useState, type ReactNode } from 'react';

import styles from './accordion.module.css';

export interface AccordionItem {
  q: ReactNode;
  a: ReactNode;
}

/** FAQ-style accordion: 14/500 question rows on hairlines, chevron rotates, answer slides open (grid-rows). One open at a time. */
export default function Accordion({ items, defaultOpen = -1 }: { items: AccordionItem[]; defaultOpen?: number }) {
  const [open, setOpen] = useState(defaultOpen);
  const id = useId();
  return (
    <div className={styles.accordion}>
      {items.map((it, i) => {
        const on = open === i;
        return (
          <div key={i} className={styles.item}>
            <button
              type="button"
              className={styles.q}
              aria-expanded={on}
              aria-controls={`${id}-${i}`}
              onClick={() => setOpen(on ? -1 : i)}
            >
              <span>{it.q}</span>
              <svg
                className={`${styles.chev} ${on ? styles.chevOpen : ''}`}
                width="14"
                height="14"
                viewBox="0 0 16 16"
                fill="none"
                stroke="currentColor"
                strokeWidth="1.8"
                aria-hidden="true"
              >
                <path d="M4 6l4 4 4-4" />
              </svg>
            </button>
            <div id={`${id}-${i}`} className={`${styles.panel} ${on ? styles.panelOpen : ''}`}>
              <div className={styles.panelInner}>
                <div className={styles.a}>{it.a}</div>
              </div>
            </div>
          </div>
        );
      })}
    </div>
  );
}
