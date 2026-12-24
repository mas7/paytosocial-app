'use client';

import { useState } from 'react';

import { Badge } from '@/components/ds';

import DatePicker, { dateKey } from './DatePicker';
import Dropzone, { type DropzoneState } from './Dropzone';
import FileRow from './FileRow';
import QuickTimes from './QuickTimes';
import TimeSelect from './TimeSelect';
import TimezoneSelect from './TimezoneSelect';
import styles from './pickers.module.css';

const TODAY = new Date(2026, 8, 4);
const DOTS: Record<string, number> = {
  '2026-09-08': 1,
  '2026-09-12': 2,
  '2026-09-15': 1,
  '2026-09-22': 3,
  '2026-09-29': 1,
};
const NEXT: Record<DropzoneState, DropzoneState> = {
  idle: 'dragging',
  dragging: 'error',
  error: 'idle',
};
const ERROR_HINT: Partial<Record<DropzoneState, string>> = {
  error: 'reel-final.mov is too large (max 100 MB)',
};
const LONG = new Intl.DateTimeFormat('en-US', { weekday: 'short', month: 'short', day: 'numeric' });

const CAL_ICON = (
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

/** Gallery: the 320px picker card, dropzone + file rows, and the composer's scheduling row. */
export default function PickersShowcase() {
  const [date, setDate] = useState<Date | null>(new Date(2026, 8, 12));
  const [time, setTime] = useState<string | null>('09:00');
  const [tz, setTz] = useState<string | null>('Africa/Cairo');
  const [dz, setDz] = useState<DropzoneState>('idle');
  const [quick, setQuick] = useState<string | null>('best');
  const [dateOpen, setDateOpen] = useState(false);

  return (
    <section id="pickers" className={styles.section}>
      <div>
        <div className={styles.eyebrow}>COMPONENTS</div>
        <h2 className={styles.h2}>Date &amp; time picker, file upload</h2>
      </div>

      <div className={styles.pickerLayout}>
        <div className={styles.pickerCard}>
          <DatePicker value={date} onChange={setDate} dots={DOTS} min={TODAY} today={TODAY} />
          <div className={styles.pickerTimeRow}>
            <TimeSelect compact value={time} onChange={setTime} tags={{ '09:00': 'Best time' }} />
            <TimezoneSelect compact short value={tz} onChange={setTz} />
          </div>
          <div className={styles.selectedLabel}>
            <span>
              Selected: <b>{date ? `${LONG.format(date)} · ${time ?? '—'}` : '—'}</b>
            </span>
            <span>dots = posts that day</span>
          </div>
        </div>

        <div style={{ display: 'flex', flexDirection: 'column', gap: 16 }}>
          <Dropzone state={dz} hint={ERROR_HINT[dz]} onClick={() => setDz(NEXT[dz])} />
          <div className={styles.fileGrid}>
            <div style={{ flex: 1, minWidth: 0 }}>
              <FileRow
                name="launch-hero.jpg"
                status="uploading"
                progress={64}
                size="1.2 MB"
                thumb="https://images.unsplash.com/photo-1497366216548-37526070297c?w=200&q=60&auto=format&fit=crop"
              />
            </div>
            <div style={{ flex: 1, minWidth: 0 }}>
              <FileRow
                name="bts-cut-2.mp4"
                status="done"
                size="18.4 MB"
                duration="0:42"
                thumb="https://images.unsplash.com/photo-1531973576160-7125cd663d86?w=200&q=60&auto=format&fit=crop"
                onRemove={() => {}}
              />
            </div>
            <div style={{ flex: 1, minWidth: 0 }}>
              <FileRow
                name="reel-final.mov"
                status="error"
                error="Too large for Instagram (max 100 MB)"
              />
            </div>
          </div>
          <div className={styles.caption}>
            Dropzone cycles idle → dragging → error on click. Files: uploading, done, error.
          </div>
        </div>
      </div>

      <div style={{ display: 'flex', flexDirection: 'column', gap: 12 }}>
        <div style={{ display: 'flex', gap: 8, alignItems: 'center' }}>
          <Badge mono>Composer</Badge>
          <span className={styles.caption}>
            Same picker API in the scheduling row: date popover (sm), time, time zone, quick pills.
          </span>
        </div>
        <div className={styles.schedule}>
          <div className={styles.scheduleGrid}>
            <div style={{ position: 'relative', minWidth: 0 }}>
              <button
                type="button"
                className={`${styles.ddTrigger} ${dateOpen ? styles.ddOpen : ''}`}
                aria-haspopup="dialog"
                aria-expanded={dateOpen}
                onClick={() => setDateOpen((o) => !o)}
              >
                {CAL_ICON}
                <span className={styles.ddLabel}>{date ? LONG.format(date) : 'Pick a date'}</span>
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
              {dateOpen && (
                <div className={styles.datePop} role="dialog" aria-label="Pick a date">
                  <DatePicker
                    size="sm"
                    value={date}
                    onChange={setDate}
                    dots={DOTS}
                    min={TODAY}
                    today={TODAY}
                    footer={
                      <>
                        <span>Dots = posts already scheduled</span>
                        <a
                          href="#pickers"
                          onClick={(e) => {
                            e.preventDefault();
                            setDateOpen(false);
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
            <TimeSelect value={time} onChange={setTime} tags={{ '09:00': 'Best time' }} />
            <TimezoneSelect value={tz} onChange={setTz} />
          </div>
          <QuickTimes
            value={quick}
            onChange={(v) => {
              setQuick(v);
              if (v === 'best') setTime('09:00');
              if (v === 'lunch') setTime('12:30');
              if (v === 'evening') setTime('18:00');
            }}
            options={[
              { value: 'now', label: 'Now' },
              { value: 'best', label: 'Best time · 09:00' },
              { value: 'lunch', label: 'Lunch · 12:30' },
              { value: 'evening', label: 'Evening · 18:00' },
            ]}
          />
        </div>
        <div className={styles.caption}>
          Dropdowns: ↑↓ move, ↵ selects, Esc closes, click outside closes. Time zone list is
          searchable; selected date key {date ? dateKey(date) : '—'}.
        </div>
      </div>
    </section>
  );
}
