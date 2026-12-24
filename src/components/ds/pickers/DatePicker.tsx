'use client';

import { useState } from 'react';

import styles from './pickers.module.css';

const MONTHS = [
  'January',
  'February',
  'March',
  'April',
  'May',
  'June',
  'July',
  'August',
  'September',
  'October',
  'November',
  'December',
];
const HEAD = ['M', 'T', 'W', 'T', 'F', 'S', 'S'];

/** Local-date key `YYYY-MM-DD` used by `dots` and comparisons. */
export function dateKey(d: Date) {
  const p = (n: number) => String(n).padStart(2, '0');
  return `${d.getFullYear()}-${p(d.getMonth() + 1)}-${p(d.getDate())}`;
}

interface Props {
  /** Selected day (time ignored). */
  value?: Date | null;
  onChange?: (date: Date) => void;
  /** `dateKey` → number of posts that day; renders up to 3 dots under the number. */
  dots?: Record<string, number>;
  /** Days before this are disabled. */
  min?: Date;
  /** Month shown initially (defaults to `value` or today). */
  initialMonth?: Date;
  /** `sm` is the composer dropdown flavour: 32px days, 26px nav. */
  size?: 'md' | 'sm';
  /** Footer under the grid, e.g. "Dots = posts already scheduled" + Done link. */
  footer?: React.ReactNode;
  /** "Today" reference; defaults to the runtime date. */
  today?: Date;
}

/** Month calendar (Monday-first) with selected / today / disabled days and post-count dots. */
export default function DatePicker({
  value,
  onChange,
  dots,
  min,
  initialMonth,
  size = 'md',
  footer,
  today,
}: Props) {
  const seed = initialMonth ?? value ?? new Date();
  const [month, setMonth] = useState(() => new Date(seed.getFullYear(), seed.getMonth(), 1));
  const y = month.getFullYear();
  const m = month.getMonth();
  const offset = (month.getDay() + 6) % 7;
  const dim = new Date(y, m + 1, 0).getDate();
  const cells = Math.ceil((offset + dim) / 7) * 7;
  const todayKey = dateKey(today ?? new Date());
  const selKey = value ? dateKey(value) : '';
  const minKey = min ? dateKey(min) : '';

  return (
    <div className={`${styles.dp} ${size === 'sm' ? styles.dpSm : ''}`}>
      <div className={styles.dpNav}>
        <button
          type="button"
          className={styles.dpNavBtn}
          aria-label="Previous month"
          onClick={() => setMonth(new Date(y, m - 1, 1))}
        >
          ‹
        </button>
        <span className={styles.dpMonth} aria-live="polite">
          {MONTHS[m]} {y}
        </span>
        <button
          type="button"
          className={styles.dpNavBtn}
          aria-label="Next month"
          onClick={() => setMonth(new Date(y, m + 1, 1))}
        >
          ›
        </button>
      </div>
      <div className={styles.dpGrid} aria-hidden="true">
        {HEAD.map((h, i) => (
          <span key={i} className={styles.dpHead}>
            {h}
          </span>
        ))}
      </div>
      <div className={styles.dpGrid} role="grid">
        {Array.from({ length: cells }, (_, i) => {
          const n = i - offset + 1;
          if (n < 1 || n > dim) return <span key={i} />;
          const d = new Date(y, m, n);
          const key = dateKey(d);
          const disabled = !!minKey && key < minKey;
          const count = Math.min(3, dots?.[key] ?? 0);
          const cn = [
            styles.dpDay,
            key === todayKey ? styles.dpToday : '',
            key === selKey ? styles.dpSelected : '',
            disabled ? styles.dpDisabled : '',
          ]
            .filter(Boolean)
            .join(' ');
          return (
            <button
              key={i}
              type="button"
              className={cn}
              disabled={disabled}
              aria-pressed={key === selKey}
              aria-label={`${MONTHS[m]} ${n}, ${y}${count ? ` · ${dots?.[key]} posts` : ''}`}
              title={disabled ? 'In the past' : count ? `${dots?.[key]} scheduled` : undefined}
              onClick={() => onChange?.(d)}
            >
              {n}
              {count > 0 && (
                <span className={styles.dpDots} aria-hidden="true">
                  {Array.from({ length: count }, (_, k) => (
                    <span key={k} className={styles.dpDot} />
                  ))}
                </span>
              )}
            </button>
          );
        })}
      </div>
      {footer && <div className={styles.dpFoot}>{footer}</div>}
    </div>
  );
}
