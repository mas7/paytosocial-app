'use client';

import { useEffect, useId, useMemo, useRef, useState, type KeyboardEvent, type ReactNode } from 'react';
import { createPortal } from 'react-dom';

import useAnchoredPanel, { portalHost } from '../overlays/useAnchoredPanel';

import Field from './Field';
import styles from './forms.module.css';

export type DropdownTone = 'neutral' | 'success' | 'warning' | 'danger';

export interface DropdownOption {
  value: string;
  label: string;
  /** 12px ink-500 second line (handle, description). */
  sub?: string;
  /** Small right-aligned tag, e.g. `{ label: 'Reconnect', tone: 'danger' }`. */
  tag?: { label: string; tone?: DropdownTone };
  /** Listed but not selectable (rendered at 50% opacity). */
  disabled?: boolean;
  /** Content of the 24px circular icon (initials or a platform mark). */
  icon?: ReactNode;
  /** Background of the icon circle. */
  iconBg?: string;
}

export interface DropdownGroup {
  group: string;
  options: DropdownOption[];
}

export type DropdownItem = DropdownOption | DropdownGroup;

interface Base {
  items: DropdownItem[];
  label?: ReactNode;
  helper?: ReactNode;
  /** Error message; red border + ring. */
  error?: ReactNode;
  /** Adds the search row; type to filter by label/sub. */
  searchable?: boolean;
  placeholder?: string;
  searchPlaceholder?: string;
  disabled?: boolean;
  /** Custom icon-circle content per option (overrides `option.icon`). */
  renderIcon?: (option: DropdownOption) => ReactNode;
  className?: string;
}

type SingleProps = Base & { multi?: false; value?: string | null; onChange?: (value: string) => void };
type MultiProps = Base & { multi: true; values?: string[]; onChange?: (values: string[]) => void };

const TONE: Record<DropdownTone, string> = {
  neutral: '',
  success: styles.tagSuccess,
  warning: styles.tagWarning,
  danger: styles.tagDanger,
};

const isGroup = (i: DropdownItem): i is DropdownGroup => 'group' in i;

const Tick = ({ size = 14, color = 'currentColor' }: { size?: number; color?: string }) => (
  <svg width={size} height={size} viewBox="0 0 10 10" fill="none" stroke={color} strokeWidth="1.8" aria-hidden="true">
    <path d="M2 5l2.2 2.2L8 3" />
  </svg>
);

/**
 * Custom select / combobox — no native `<select>`. Type to search, ↑↓ move, ↵ picks, Esc closes,
 * click outside dismisses. Variants: plain, searchable, grouped with icons + tags, multi (chips + footer).
 * The panel is portaled and fixed-positioned against the field (see `useAnchoredPanel`), so
 * `overflow: hidden` containers don't clip it.
 */
export default function Dropdown(props: SingleProps | MultiProps) {
  const { items, label, helper, error, searchable, placeholder = 'Select…', searchPlaceholder = 'Search…', disabled, renderIcon, className } = props;
  const id = useId();
  const root = useRef<HTMLDivElement>(null);
  const list = useRef<HTMLUListElement>(null);
  const trigger = useRef<HTMLButtonElement>(null);
  /** Where the open panel is portaled to; null while closed. */
  const [host, setHost] = useState<HTMLElement | null>(null);
  const open = host !== null;
  const [query, setQuery] = useState('');
  const [active, setActive] = useState(-1);

  const selected = useMemo(() => (props.multi ? (props.values ?? []) : props.value ? [props.value] : []), [props]);
  const all = useMemo(() => items.flatMap((i) => (isGroup(i) ? i.options : [i])), [items]);

  // Filtered rows, with option indices used for keyboard navigation.
  const q = query.trim().toLowerCase();
  const match = (o: DropdownOption) => !q || `${o.label} ${o.sub ?? ''}`.toLowerCase().includes(q);
  const rows: ({ kind: 'group'; label: string } | { kind: 'option'; o: DropdownOption; idx: number })[] = [];
  let idx = 0;
  for (const i of items) {
    const opts = (isGroup(i) ? i.options : [i]).filter(match);
    if (!opts.length) continue;
    if (isGroup(i)) rows.push({ kind: 'group', label: i.group });
    for (const o of opts) rows.push({ kind: 'option', o, idx: idx++ });
  }
  const options = rows.flatMap((r) => (r.kind === 'option' ? [r.o] : []));

  const panel = useAnchoredPanel<HTMLDivElement>(open, root, { gap: 6, matchWidth: true });

  const close = () => {
    setHost(null);
    setQuery('');
    setActive(-1);
  };

  const pick = (o: DropdownOption) => {
    if (o.disabled) return;
    if (props.multi) {
      const cur = props.values ?? [];
      props.onChange?.(cur.includes(o.value) ? cur.filter((v) => v !== o.value) : [...cur, o.value]);
    } else {
      props.onChange?.(o.value);
      close();
      trigger.current?.focus();
    }
  };

  const openAt = (i: number) => {
    setHost(portalHost(root.current));
    setActive(i);
  };

  const step = (dir: 1 | -1) => {
    if (!options.length) return;
    let i = active;
    for (let n = 0; n < options.length; n++) {
      i = (i + dir + options.length) % options.length;
      if (!options[i].disabled) break;
    }
    setActive(i);
  };

  const onKey = (e: KeyboardEvent) => {
    if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
      e.preventDefault();
      if (!open) return openAt(Math.max(0, all.findIndex((o) => selected.includes(o.value))));
      step(e.key === 'ArrowDown' ? 1 : -1);
    } else if (e.key === 'Enter') {
      e.preventDefault();
      if (open && options[active]) pick(options[active]);
      else if (!open) openAt(-1);
    } else if (e.key === 'Escape' && open) {
      e.preventDefault();
      close();
      trigger.current?.focus();
    } else if (e.key === 'Tab' && open) {
      // The panel lives at the end of its host, so hand focus back to the trigger and let Tab move on from there.
      close();
      trigger.current?.focus();
    }
  };

  useEffect(() => {
    if (!open) return;
    const onDown = (e: MouseEvent) => {
      const t = e.target as Node;
      if (!root.current?.contains(t) && !panel.current?.contains(t)) close();
    };
    document.addEventListener('mousedown', onDown);
    return () => document.removeEventListener('mousedown', onDown);
  }, [open, panel]);

  useEffect(() => {
    list.current?.querySelector(`[data-idx="${active}"]`)?.scrollIntoView({ block: 'nearest' });
  }, [active]);

  const summary = props.multi
    ? selected.length
      ? `${selected.length} selected`
      : null
    : (all.find((o) => o.value === props.value)?.label ?? null);

  const listId = `${id}-list`;
  const labelId = `${id}-label`;
  const activeId = active >= 0 ? `${id}-opt-${active}` : undefined;

  return (
    <Field as="div" label={label} labelId={labelId} helper={helper} error={error} disabled={disabled} className={className}>
      <div ref={root} className={styles.dd}>
        <button
          ref={trigger}
          type="button"
          role="combobox"
          aria-expanded={open}
          aria-haspopup="listbox"
          aria-controls={listId}
          aria-labelledby={label ? labelId : undefined}
          aria-activedescendant={searchable ? undefined : activeId}
          aria-invalid={!!error || undefined}
          disabled={disabled}
          onClick={() => (open ? close() : openAt(-1))}
          onKeyDown={onKey}
          className={[styles.trigger, open ? styles.open : '', error ? styles.invalid : ''].filter(Boolean).join(' ')}
        >
          <span className={[styles.triggerLabel, summary ? '' : styles.placeholder].join(' ')}>{summary ?? placeholder}</span>
          <svg className={styles.chevron} width="12" height="12" viewBox="0 0 16 16" fill="none" stroke="currentColor" strokeWidth="1.8" aria-hidden="true">
            <path d="M4 6l4 4 4-4" />
          </svg>
        </button>

        {host && createPortal(
          <div ref={panel} className={styles.panel}>
            {searchable && (
              <div className={styles.search}>
                <svg width="14" height="14" viewBox="0 0 16 16" fill="none" stroke="currentColor" strokeWidth="1.6" aria-hidden="true">
                  <circle cx="7" cy="7" r="4.5" />
                  <path d="M10.5 10.5L14 14" />
                </svg>
                <input
                  autoFocus
                  value={query}
                  placeholder={searchPlaceholder}
                  aria-controls={listId}
                  aria-activedescendant={activeId}
                  onChange={(e) => {
                    setQuery(e.target.value);
                    setActive(0);
                  }}
                  onKeyDown={onKey}
                  className={styles.searchInput}
                />
              </div>
            )}
            <ul ref={list} id={listId} role="listbox" aria-multiselectable={props.multi || undefined} className={styles.list}>
              {rows.map((r) =>
                r.kind === 'group' ? (
                  <li key={`g-${r.label}`} role="presentation" className={styles.groupLabel}>
                    {r.label}
                  </li>
                ) : (
                  <li
                    key={r.o.value}
                    id={`${id}-opt-${r.idx}`}
                    data-idx={r.idx}
                    role="option"
                    aria-selected={selected.includes(r.o.value)}
                    aria-disabled={r.o.disabled || undefined}
                    onMouseEnter={() => setActive(r.idx)}
                    onMouseDown={(e) => e.preventDefault()}
                    onClick={() => pick(r.o)}
                    className={[styles.option, r.idx === active ? styles.active : '', r.o.disabled ? styles.disabled : ''].filter(Boolean).join(' ')}
                  >
                    {props.multi && (
                      <span className={[styles.box, selected.includes(r.o.value) ? styles.boxOn : ''].join(' ')} aria-hidden="true">
                        {selected.includes(r.o.value) && <Tick size={10} />}
                      </span>
                    )}
                    {(renderIcon || r.o.icon) && (
                      <span className={styles.icon} style={r.o.iconBg ? { background: r.o.iconBg } : undefined} aria-hidden="true">
                        {renderIcon ? renderIcon(r.o) : r.o.icon}
                      </span>
                    )}
                    <span className={styles.optionText}>
                      <span>{r.o.label}</span>
                      {r.o.sub && <span className={styles.sub}>{r.o.sub}</span>}
                    </span>
                    {r.o.tag && <span className={[styles.tag, TONE[r.o.tag.tone ?? 'neutral']].join(' ')}>{r.o.tag.label}</span>}
                    {!props.multi && selected.includes(r.o.value) && (
                      <span className={styles.tick}>
                        <Tick />
                      </span>
                    )}
                  </li>
                ),
              )}
              {!rows.length && <li className={styles.empty}>No matches for “{query}”</li>}
            </ul>
            {props.multi && (
              <div className={styles.footer}>
                <span className={styles.footerCount}>{selected.length} selected</span>
                <span className={styles.footerActions}>
                  <button type="button" onClick={() => props.onChange?.([])}>
                    Clear
                  </button>
                  <button type="button" onClick={close}>
                    Done
                  </button>
                </span>
              </div>
            )}
          </div>,
          host,
        )}
      </div>

      {props.multi && selected.length > 0 && (
        <span className={styles.chips}>
          {selected.map((v) => (
            <span key={v} className={styles.chip}>
              {all.find((o) => o.value === v)?.label ?? v}
              <button
                type="button"
                aria-label={`Remove ${v}`}
                onClick={() => props.onChange?.(selected.filter((x) => x !== v))}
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
