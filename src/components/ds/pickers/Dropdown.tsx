'use client';

import { type KeyboardEvent, type ReactNode, useEffect, useMemo, useRef, useState } from 'react';

import styles from './pickers.module.css';

export interface DropdownOption {
  value: string;
  label: string;
  /** Second line, 12px ink-500 (e.g. "GMT+2"). */
  sub?: string;
  /** Small brand tag on the right (e.g. "Best time"). */
  tag?: string;
  /** Consecutive options sharing a group get an uppercase header. */
  group?: string;
}

interface Props {
  value?: string | null;
  onChange: (value: string) => void;
  options: DropdownOption[];
  placeholder?: string;
  /** Leading 14px icon in the trigger. */
  icon?: ReactNode;
  /** Accessible name for the trigger. */
  label: string;
  /** Adds the search field on top of the list. */
  searchable?: boolean;
  searchPlaceholder?: string;
  /** Panel width; defaults to the trigger width. */
  panelWidth?: number | string;
  /** 34px trigger, mono 13px value (the picker card's time field). */
  compact?: boolean;
  /** Value text in mono. */
  mono?: boolean;
}

const Chevron = (
  <svg
    width="12"
    height="12"
    viewBox="0 0 16 16"
    fill="none"
    stroke="#64748B"
    strokeWidth="1.8"
    aria-hidden="true"
  >
    <path d="M4 6l4 4 4-4" />
  </svg>
);

/**
 * Listbox dropdown shared by TimeSelect and TimezoneSelect: 36px trigger, panel with optional search,
 * grouped options, ↑↓ ↵ Esc keyboard, click-outside close.
 */
export default function Dropdown({
  value,
  onChange,
  options,
  placeholder = 'Select…',
  icon,
  label,
  searchable,
  searchPlaceholder = 'Search…',
  panelWidth,
  compact,
  mono,
}: Props) {
  const [open, setOpen] = useState(false);
  const [query, setQuery] = useState('');
  const [active, setActive] = useState(-1);
  const root = useRef<HTMLDivElement>(null);
  const list = useRef<HTMLDivElement>(null);
  const selected = options.find((o) => o.value === value);

  const items = useMemo(() => {
    const q = query.trim().toLowerCase();
    return q
      ? options.filter((o) => `${o.label} ${o.sub ?? ''}`.toLowerCase().includes(q))
      : options;
  }, [options, query]);

  useEffect(() => {
    if (!open) return;
    const onDown = (e: MouseEvent) => {
      if (!root.current?.contains(e.target as Node)) setOpen(false);
    };
    document.addEventListener('mousedown', onDown);
    return () => document.removeEventListener('mousedown', onDown);
  }, [open]);

  useEffect(() => {
    if (!open || active < 0) return;
    list.current
      ?.querySelector<HTMLElement>(`[data-i="${active}"]`)
      ?.scrollIntoView({ block: 'nearest' });
  }, [open, active]);

  const toggle = () => {
    if (open) return setOpen(false);
    setQuery('');
    setActive(
      Math.max(
        0,
        items.findIndex((o) => o.value === value)
      )
    );
    setOpen(true);
  };

  const pick = (o: DropdownOption) => {
    onChange(o.value);
    setOpen(false);
  };

  const onKey = (e: KeyboardEvent) => {
    if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
      e.preventDefault();
      if (!open) return toggle();
      const dir = e.key === 'ArrowDown' ? 1 : -1;
      setActive((a) => (a + dir + items.length) % Math.max(1, items.length));
    } else if (e.key === 'Enter') {
      if (!open) return toggle();
      e.preventDefault();
      if (items[active]) pick(items[active]);
    } else if (e.key === 'Escape' && open) {
      e.preventDefault();
      setOpen(false);
    }
  };

  return (
    <div ref={root} className={styles.dd}>
      <button
        type="button"
        className={[styles.ddTrigger, compact ? styles.ddCompact : '', open ? styles.ddOpen : '']
          .filter(Boolean)
          .join(' ')}
        aria-label={label}
        aria-haspopup="listbox"
        aria-expanded={open}
        onClick={toggle}
        onKeyDown={onKey}
      >
        {icon && <span className={styles.ddIcon}>{icon}</span>}
        <span
          className={[
            styles.ddLabel,
            mono && selected ? styles.ddMono : '',
            selected ? '' : styles.ddPlaceholder,
          ]
            .filter(Boolean)
            .join(' ')}
        >
          {selected?.label ?? placeholder}
        </span>
        {Chevron}
      </button>
      {open && (
        <div className={styles.ddPanel} style={{ width: panelWidth }}>
          {searchable && (
            <div className={styles.ddSearch}>
              <svg
                width="14"
                height="14"
                viewBox="0 0 16 16"
                fill="none"
                stroke="#94A3B8"
                strokeWidth="1.6"
                aria-hidden="true"
              >
                <circle cx="7" cy="7" r="4.5" />
                <path d="M10.5 10.5L14 14" />
              </svg>
              <input
                autoFocus
                value={query}
                onChange={(e) => {
                  setQuery(e.target.value);
                  setActive(0);
                }}
                onKeyDown={onKey}
                placeholder={searchPlaceholder}
                aria-label={searchPlaceholder}
              />
            </div>
          )}
          <div ref={list} className={styles.ddList} role="listbox" aria-label={label}>
            {items.map((o, i) => {
              const header = o.group && o.group !== items[i - 1]?.group ? o.group : null;
              const checked = o.value === value;
              return (
                <div key={o.value}>
                  {header && <div className={styles.ddGroup}>{header}</div>}
                  <div
                    role="option"
                    aria-selected={checked}
                    data-i={i}
                    className={`${styles.ddOption} ${i === active ? styles.ddActive : ''}`}
                    onMouseEnter={() => setActive(i)}
                    onClick={() => pick(o)}
                  >
                    <span className={styles.ddOptionText}>
                      <span>{o.label}</span>
                      {o.sub && <span className={styles.ddSub}>{o.sub}</span>}
                    </span>
                    {o.tag && <span className={styles.ddTag}>{o.tag}</span>}
                    {checked && (
                      <svg
                        width="14"
                        height="14"
                        viewBox="0 0 10 10"
                        fill="none"
                        stroke="#1D4ED8"
                        strokeWidth="1.8"
                        aria-hidden="true"
                      >
                        <path d="M2 5l2.2 2.2L8 3" />
                      </svg>
                    )}
                  </div>
                </div>
              );
            })}
            {items.length === 0 && <div className={styles.ddEmpty}>No matches for “{query}”</div>}
          </div>
        </div>
      )}
    </div>
  );
}
