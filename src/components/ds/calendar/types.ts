import type { PlatformKey } from '@/components/sections/hero-plan/platforms';

import type { PostStatus } from '../StatusChip';

export type CalendarView = 'month' | 'week';

export interface CalendarPost {
  id: string | number;
  /** Local calendar day (time-of-day ignored; `time` carries it). */
  date: Date;
  /** "HH:MM" 24h. */
  time: string;
  platform: PlatformKey;
  status: PostStatus;
  title: string;
  /** Account handle / page name shown in detail + cards. */
  account: string;
  body?: string;
  /** Failure reason (failed posts). */
  error?: string;
  imageUrl?: string;
  /** Live URL on the platform (published posts). */
  url?: string;
}

/* ---- date helpers (local time, Monday-first weeks) ---- */

export const sameDay = (a: Date, b: Date) =>
  a.getFullYear() === b.getFullYear() &&
  a.getMonth() === b.getMonth() &&
  a.getDate() === b.getDate();

export const addDays = (d: Date, n: number) => {
  const x = new Date(d.getFullYear(), d.getMonth(), d.getDate());
  x.setDate(x.getDate() + n);
  return x;
};

export const startOfWeek = (d: Date) => addDays(d, -((d.getDay() + 6) % 7));

/** "Sep 14" */
export const fmtDay = (d: Date) =>
  d.toLocaleDateString('en-US', { month: 'short', day: 'numeric' });

/** "Sep 14, 09:00" */
export const fmtWhen = (p: CalendarPost) => `${fmtDay(p.date)}, ${p.time}`;

export const byTime = (a: CalendarPost, b: CalendarPost) => a.time.localeCompare(b.time);
