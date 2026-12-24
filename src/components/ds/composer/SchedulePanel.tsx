'use client';

import { useEffect, useRef, useState } from 'react';

import { DatePicker, QuickTimes, TimeSelect, TimezoneSelect } from '@/components/ds';

import styles from './composer.module.css';

export const LONG_DATE = new Intl.DateTimeFormat('en-US', {
  weekday: 'short',
  month: 'short',
  day: 'numeric',
});

/** "in 3 hours" / "yesterday" — Intl.RelativeTimeFormat over day/hour/minute. */
export function relTime(target: Date, now = new Date()) {
  const diff = target.getTime() - now.getTime();
  const abs = Math.abs(diff);
  const rtf = new Intl.RelativeTimeFormat('en', { numeric: 'auto' });
  const units: [Intl.RelativeTimeFormatUnit, number][] = [
    ['day', 864e5],
    ['hour', 36e5],
    ['minute', 6e4],
  ];
  for (const [u, ms] of units) if (abs >= ms) return rtf.format(Math.round(diff / ms), u);
  return diff >= 0 ? 'in a moment' : 'just now';
}

/** Local Date for a day + `HH:MM` (the zone is carried separately in the payload). */
export function at(date: Date, time: string) {
  const [h, m] = time.split(':').map(Number);
  return new Date(date.getFullYear(), date.getMonth(), date.getDate(), h, m);
}

const addDays = (d: Date, n: number) => new Date(d.getFullYear(), d.getMonth(), d.getDate() + n);

interface Props {
  date: Date;
  time: string;
  timezone: string | null;
  onChange: (patch: { date?: Date; time?: string; timezone?: string }) => void;
  /** `dateKey` → scheduled posts that day (dots in the calendar). */
  dots?: Record<string, number>;
  platformName: string;
  today?: Date;
}

const CAL = (
  <svg
    width="14"
    height="14"
    viewBox="0 0 16 16"
    fill="none"
    stroke="#64748B"
    strokeWidth="1.6"
    style={{ flex: 'none' }}
    aria-hidden="true"
  >
    <rect x="2" y="3" width="12" height="11" rx="1.5" />
    <path d="M2 7h12M5 1.5v3M11 1.5v3" />
  </svg>
);

/** Schedule panel: date popover (DatePicker sm) · time · zone, quick pills, summary line with relative time. */
export default function SchedulePanel({
  date,
  time,
  timezone,
  onChange,
  dots,
  platformName,
  today,
}: Props) {
  const [open, setOpen] = useState(false);
  const [quick, setQuick] = useState<string | null>(null);
  const wrap = useRef<HTMLDivElement>(null);
  const now = today ?? new Date();

  useEffect(() => {
    if (!open) return;
    const onDown = (e: MouseEvent) => {
      if (!wrap.current?.contains(e.target as Node)) setOpen(false);
    };
    document.addEventListener('mousedown', onDown);
    return () => document.removeEventListener('mousedown', onDown);
  }, [open]);

  const set = (
    patch: { date?: Date; time?: string; timezone?: string },
    q: string | null = null
  ) => {
    setQuick(q);
    onChange(patch);
  };

  const nextMonday = addDays(now, (8 - now.getDay()) % 7 || 7);
  const QUICK = [
    { value: 'best', label: 'Best time · 09:00', patch: { time: '09:00' } },
    {
      value: 'tomorrow',
      label: 'Tomorrow · 09:00',
      patch: { date: addDays(now, 1), time: '09:00' },
    },
    { value: 'evening', label: 'Tonight · 18:00', patch: { date: now, time: '18:00' } },
    { value: 'monday', label: 'Next Mon · 09:00', patch: { date: nextMonday, time: '09:00' } },
  ];

  const target = at(date, time);
  const diff = target.getTime() - now.getTime();
  const note =
    diff < 0
      ? { cls: styles.summaryNoteDanger, text: 'That time has passed — pick a later slot.' }
      : diff < 36e5
        ? {
            cls: styles.summaryNoteWarn,
            text: 'Less than an hour away — check it over before it goes out.',
          }
        : { cls: '', text: `Publishes to ${platformName} automatically at this time.` };
  const city = timezone?.split('/').pop()?.replace(/_/g, ' ');

  return (
    <div className={styles.schedule}>
      <div className={styles.scheduleGrid}>
        <div ref={wrap} className={styles.dateWrap}>
          <button
            type="button"
            className={`${styles.dateTrigger} ${open ? styles.dateTriggerOpen : ''}`}
            aria-haspopup="dialog"
            aria-expanded={open}
            onClick={() => setOpen((o) => !o)}
          >
            {CAL}
            <span>{LONG_DATE.format(date)}</span>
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
            <div className={styles.datePop} role="dialog" aria-label="Pick a date">
              <DatePicker
                size="sm"
                value={date}
                onChange={(d) => set({ date: d })}
                dots={dots}
                min={now}
                today={now}
                footer={
                  <>
                    <span>Dots = posts already scheduled</span>
                    <a
                      href="#done"
                      onClick={(e) => {
                        e.preventDefault();
                        setOpen(false);
                      }}
                    >
                      Done
                    </a>
                  </>
                }
              />
            </div>
          )}
        </div>
        <TimeSelect
          value={time}
          onChange={(t) => set({ time: t })}
          tags={{ '09:00': 'Best time' }}
        />
        <TimezoneSelect value={timezone} onChange={(z) => set({ timezone: z })} />
      </div>
      <QuickTimes
        value={quick}
        onChange={(v) => set(QUICK.find((q) => q.value === v)!.patch, v)}
        options={QUICK}
      />
      <div className={styles.summary}>
        <span className={styles.summaryIcon}>
          <svg
            width="14"
            height="14"
            viewBox="0 0 16 16"
            fill="none"
            stroke="currentColor"
            strokeWidth="1.6"
            aria-hidden="true"
          >
            <path d="M2 13l4-5 3 3 5-7" />
          </svg>
        </span>
        <span className={styles.summaryText}>
          <b>
            {LONG_DATE.format(date)} · {time}
            {city ? ` ${city}` : ''}
          </b>
          <span className={styles.summaryRel}> · {relTime(target, now)}</span>
          <br />
          <span className={`${styles.summaryNote} ${note.cls}`}>{note.text}</span>
        </span>
        <a href="#calendar">View in calendar</a>
      </div>
    </div>
  );
}
