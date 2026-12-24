'use client';

import Dropdown, { type DropdownOption } from './Dropdown';

const CLOCK = (
  <svg
    width="14"
    height="14"
    viewBox="0 0 16 16"
    fill="none"
    stroke="currentColor"
    strokeWidth="1.6"
    aria-hidden="true"
  >
    <circle cx="8" cy="8" r="6" />
    <path d="M8 4.5V8l2.5 1.5" />
  </svg>
);

/** All 96 quarter-hour slots as `HH:MM`. */
export const TIME_SLOTS: string[] = Array.from({ length: 96 }, (_, i) => {
  const p = (n: number) => String(n).padStart(2, '0');
  return `${p(Math.floor(i / 4))}:${p((i % 4) * 15)}`;
});

interface Props {
  /** `HH:MM`, 15-minute steps. */
  value?: string | null;
  onChange: (time: string) => void;
  /** Tag shown next to a slot, e.g. `{ '09:00': 'Best time' }`. */
  tags?: Record<string, string>;
  /** 34px mono field for the picker card. */
  compact?: boolean;
  placeholder?: string;
}

/** Time dropdown: quarter-hour options, mono value, clock icon. */
export default function TimeSelect({
  value,
  onChange,
  tags,
  compact,
  placeholder = 'Time',
}: Props) {
  const options: DropdownOption[] = TIME_SLOTS.map((t) => ({ value: t, label: t, tag: tags?.[t] }));
  return (
    <Dropdown
      label="Time"
      icon={CLOCK}
      mono
      compact={compact}
      value={value}
      onChange={onChange}
      options={options}
      placeholder={placeholder}
    />
  );
}
