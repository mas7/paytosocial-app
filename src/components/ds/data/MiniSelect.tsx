'use client';

import { useEffect, useId, useRef, useState } from 'react';

import styles from './data.module.css';

export interface SelectOption {
  value: string;
  label: string;
}

interface Base {
  options: SelectOption[];
  /** Accessible name for the trigger. */
  label: string;
  placeholder?: string;
  /** Fixed trigger text (multi-selects usually show a noun like "Columns"). */
  display?: string;
  width?: number | string;
  /** 28px trigger (table footer). */
  size?: 'md' | 'sm';
  /** Open the panel above the trigger. */
  up?: boolean;
}

type Props =
  | (Base & { multi?: false; value: string; onChange: (v: string) => void })
  | (Base & { multi: true; value: string[]; onChange: (v: string[]) => void });

const Check = ({ color = '#fff' }: { color?: string }) => (
  <svg
    width="10"
    height="10"
    viewBox="0 0 10 10"
    fill="none"
    stroke={color}
    strokeWidth="1.8"
    aria-hidden="true"
  >
    <path d="M2 5l2.2 2.2L8 3" />
  </svg>
);

/**
 * Table-internal select: ↑↓ move, ↵/Space pick, Esc closes, click outside closes.
 * ponytail: the forms group ships the real Dropdown (search, groups, icons); swap this out when it lands.
 */
export default function MiniSelect(props: Props) {
  const { options, label, placeholder = 'Select…', display, width, size = 'md', up } = props;
  const [open, setOpen] = useState(false);
  const [active, setActive] = useState(0);
  const root = useRef<HTMLDivElement>(null);
  const id = useId();

  useEffect(() => {
    if (!open) return;
    const onDoc = (e: MouseEvent) => {
      if (!root.current?.contains(e.target as Node)) setOpen(false);
    };
    document.addEventListener('mousedown', onDoc);
    return () => document.removeEventListener('mousedown', onDoc);
  }, [open]);

  const isSelected = (v: string) => (props.multi ? props.value.includes(v) : props.value === v);
  const pick = (v: string) => {
    if (props.multi) {
      props.onChange(
        props.value.includes(v) ? props.value.filter((x) => x !== v) : [...props.value, v]
      );
    } else {
      props.onChange(v);
      setOpen(false);
    }
  };

  const onKey = (e: React.KeyboardEvent) => {
    if (e.key === 'Escape') return setOpen(false);
    if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
      e.preventDefault();
      if (!open) return setOpen(true);
      setActive((a) => (a + (e.key === 'ArrowDown' ? 1 : options.length - 1)) % options.length);
    }
    if (e.key === 'Enter' || e.key === ' ') {
      e.preventDefault();
      if (!open) return setOpen(true);
      pick(options[active].value);
    }
  };

  const text =
    display ?? (props.multi ? undefined : options.find((o) => o.value === props.value)?.label);

  return (
    <div
      ref={root}
      className={[
        styles.sel,
        open ? styles.selOpen : '',
        size === 'sm' ? styles.selSm : '',
        up ? styles.selUp : '',
      ]
        .filter(Boolean)
        .join(' ')}
      style={{ width }}
    >
      <button
        type="button"
        className={styles.selBtn}
        aria-haspopup="listbox"
        aria-expanded={open}
        aria-controls={id}
        aria-label={label}
        onClick={() => setOpen((o) => !o)}
        onKeyDown={onKey}
      >
        <span className={`${styles.selLabel} ${text ? '' : styles.selPlaceholder}`}>
          {text ?? placeholder}
        </span>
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
      </button>
      {open && (
        <div className={styles.selPanel}>
          <ul
            className={styles.selList}
            role="listbox"
            id={id}
            aria-multiselectable={props.multi || undefined}
          >
            {options.map((o, i) => {
              const on = isSelected(o.value);
              return (
                <li
                  key={o.value}
                  role="option"
                  aria-selected={on}
                  data-active={i === active}
                  className={styles.selOpt}
                  onMouseEnter={() => setActive(i)}
                  onClick={() => pick(o.value)}
                >
                  {props.multi && (
                    <span className={`${styles.cb} ${on ? styles.cbOn : ''}`} aria-hidden="true">
                      {on && <Check />}
                    </span>
                  )}
                  <span>{o.label}</span>
                  {!props.multi && on && <Check color="#1D4ED8" />}
                </li>
              );
            })}
          </ul>
        </div>
      )}
    </div>
  );
}
