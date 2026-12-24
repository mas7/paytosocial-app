'use client';

import { type KeyboardEvent, type ReactNode, useEffect, useRef, useState } from 'react';
import { createPortal } from 'react-dom';

import useAnchoredPanel, { portalHost } from '@/components/ds/overlays/useAnchoredPanel';

import styles from './posts.module.css';

export interface FilterOption {
  value: string;
  label: string;
  /** Second line, e.g. the network a channel is on. */
  sub?: string;
  icon?: ReactNode;
  /** Posts this option would show with the other filters as they are. */
  count: number;
}

export interface FilterGroup {
  label?: string;
  options: FilterOption[];
}

/**
 * A toolbar filter: "Status ▾" opens a list of options to tick, each with how many posts it would
 * show. The trigger names what is chosen ("Status: Scheduled", "Channels: 2"). Several can be ticked;
 * the menu stays open while ticking and closes on Esc, Tab or a click outside.
 */
export default function FilterMenu({
  label,
  groups,
  values,
  onChange,
}: {
  label: string;
  groups: FilterGroup[];
  values: string[];
  onChange: (values: string[]) => void;
}) {
  const [host, setHost] = useState<HTMLElement | null>(null);
  const open = host !== null;
  const wrap = useRef<HTMLDivElement>(null);
  const trigger = useRef<HTMLButtonElement>(null);
  const panel = useAnchoredPanel<HTMLDivElement>(open, wrap, { align: 'left' });

  useEffect(() => {
    if (!open) return;
    panel.current?.querySelector<HTMLButtonElement>('[role=menuitemcheckbox]')?.focus();
    const onDown = (e: PointerEvent) => {
      const t = e.target as Node;
      if (!wrap.current?.contains(t) && !panel.current?.contains(t)) setHost(null);
    };
    const onKey = (e: globalThis.KeyboardEvent) => {
      if (e.key === 'Escape' || (e.key === 'Tab' && panel.current?.contains(document.activeElement))) {
        setHost(null);
        trigger.current?.focus();
      }
    };
    document.addEventListener('pointerdown', onDown);
    document.addEventListener('keydown', onKey);
    return () => {
      document.removeEventListener('pointerdown', onDown);
      document.removeEventListener('keydown', onKey);
    };
  }, [open, panel]);

  const options = groups.flatMap((g) => g.options);
  const chosen = options.filter((o) => values.includes(o.value));
  const summary = chosen.length === 1 ? chosen[0].label : chosen.length > 1 ? `${chosen.length} chosen` : null;
  const toggle = (v: string) => onChange(values.includes(v) ? values.filter((x) => x !== v) : [...values, v]);

  const onKeyDown = (e: KeyboardEvent<HTMLDivElement>) => {
    if (e.key !== 'ArrowDown' && e.key !== 'ArrowUp') return;
    e.preventDefault();
    const items = Array.from(e.currentTarget.querySelectorAll<HTMLButtonElement>('[role=menuitemcheckbox]'));
    const i = items.indexOf(document.activeElement as HTMLButtonElement);
    items[e.key === 'ArrowDown' ? (i + 1) % items.length : (i - 1 + items.length) % items.length]?.focus();
  };

  return (
    <div ref={wrap} className={styles.filter}>
      <button
        ref={trigger}
        type="button"
        className={styles.filterTrigger}
        aria-haspopup="menu"
        aria-expanded={open}
        aria-label={label}
        onClick={(e) => {
          const target = portalHost(e.currentTarget);
          setHost((h) => (h ? null : target));
        }}
      >
        <span>
          {label}
          {summary && ':'}
        </span>
        {summary && <span className={styles.filterValue}>{summary}</span>}
        <svg width="12" height="12" viewBox="0 0 16 16" fill="none" stroke="currentColor" strokeWidth="1.8" aria-hidden="true">
          <path d="M4 6l4 4 4-4" />
        </svg>
      </button>
      {host &&
        createPortal(
          <div ref={panel} role="menu" aria-label={label} className={styles.filterPanel} onKeyDown={onKeyDown}>
            {groups.map((g, gi) => (
              <div key={g.label ?? gi} role="group" aria-label={g.label}>
                {g.label && (
                  <div className={styles.filterGroup} aria-hidden="true">
                    {g.label}
                  </div>
                )}
                {g.options.map((o) => {
                  const on = values.includes(o.value);
                  return (
                    <button
                      key={o.value}
                      type="button"
                      role="menuitemcheckbox"
                      aria-checked={on}
                      className={styles.filterOption}
                      onClick={() => toggle(o.value)}
                    >
                      <span className={`${styles.box} ${on ? styles.boxOn : ''}`} aria-hidden="true">
                        {on && (
                          <svg width="10" height="10" viewBox="0 0 10 10" fill="none" stroke="currentColor" strokeWidth="1.8">
                            <path d="M2 5l2.2 2.2L8 3" />
                          </svg>
                        )}
                      </span>
                      {o.icon && <span aria-hidden="true">{o.icon}</span>}
                      <span className={styles.filterText}>
                        <span>{o.label}</span>
                        {o.sub && <span className={styles.filterSub}>{o.sub}</span>}
                      </span>
                      <span className={styles.filterCount}>{o.count}</span>
                    </button>
                  );
                })}
              </div>
            ))}
          </div>,
          host
        )}
    </div>
  );
}
