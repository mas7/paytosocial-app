'use client';

import { useMemo } from 'react';

import Dropdown, { type DropdownOption } from './Dropdown';

const GLOBE = (
  <svg
    width="14"
    height="14"
    viewBox="0 0 16 16"
    fill="none"
    stroke="currentColor"
    strokeWidth="1.4"
    aria-hidden="true"
  >
    <circle cx="8" cy="8" r="6" />
    <path d="M2 8h12M8 2c2 2 2 10 0 12M8 2c-2 2-2 10 0 12" />
  </svg>
);

/** Curated IANA zones; ponytail: extend or swap for `Intl.supportedValuesOf('timeZone')` when needed. */
export const TIMEZONES = [
  'UTC',
  'Europe/London',
  'Europe/Paris',
  'Europe/Berlin',
  'Europe/Madrid',
  'Europe/Istanbul',
  'Africa/Cairo',
  'Asia/Dubai',
  'Asia/Karachi',
  'Asia/Kolkata',
  'Asia/Singapore',
  'Asia/Shanghai',
  'Asia/Tokyo',
  'Australia/Sydney',
  'America/Sao_Paulo',
  'America/New_York',
  'America/Chicago',
  'America/Denver',
  'America/Los_Angeles',
  'Pacific/Auckland',
];

/** "GMT+2"-style offset for an IANA zone (empty string if the runtime cannot resolve it). */
export function tzOffsetLabel(tz: string, at = new Date()) {
  try {
    const part = new Intl.DateTimeFormat('en-US', { timeZone: tz, timeZoneName: 'shortOffset' })
      .formatToParts(at)
      .find((p) => p.type === 'timeZoneName');
    return part?.value ?? '';
  } catch {
    return '';
  }
}

const cityOf = (tz: string) => tz.split('/').pop()!.replace(/_/g, ' ');

interface Props {
  /** IANA zone id. */
  value?: string | null;
  onChange: (tz: string) => void;
  /** Zones to list; defaults to `TIMEZONES`. */
  zones?: string[];
  compact?: boolean;
  /** Show the offset ("GMT+2") instead of the city as the trigger label. */
  short?: boolean;
}

/** Searchable timezone dropdown: city + GMT offset, the user's own zone grouped on top. */
export default function TimezoneSelect({
  value,
  onChange,
  zones = TIMEZONES,
  compact,
  short,
}: Props) {
  const options = useMemo<DropdownOption[]>(() => {
    const mk = (tz: string, group: string) => {
      const off = tzOffsetLabel(tz);
      return {
        value: tz,
        label: short ? off || cityOf(tz) : cityOf(tz),
        sub: short ? cityOf(tz) : off,
        group,
      };
    };
    let local = '';
    try {
      local = Intl.DateTimeFormat().resolvedOptions().timeZone;
    } catch {}
    const rest = zones.filter((z) => z !== local).map((z) => mk(z, 'All time zones'));
    return local ? [mk(local, 'Your time zone'), ...rest] : rest;
  }, [zones, short]);
  return (
    <Dropdown
      label="Time zone"
      icon={GLOBE}
      searchable
      searchPlaceholder="Search time zones"
      panelWidth={260}
      compact={compact}
      value={value}
      onChange={onChange}
      options={options}
      placeholder="Time zone"
    />
  );
}
