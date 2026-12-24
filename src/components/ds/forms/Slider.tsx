'use client';

import type { ReactNode } from 'react';

import styles from './forms.module.css';

interface Props {
  min: number;
  max: number;
  step?: number;
  value: number;
  onChange: (value: number) => void;
  /** Left caption; when set, the mono 20px readout is shown on the right. */
  label?: ReactNode;
  /** Accessible name for the range input when there is no visible label. */
  'aria-label'?: string;
  disabled?: boolean;
  className?: string;
}

/** 4px track with brand fill and an 18px thumb; a transparent native range sits on top for keyboard/a11y. */
export default function Slider({ min, max, step = 1, value, onChange, label, disabled, className, ...a11y }: Props) {
  const pct = `${((value - min) / (max - min)) * 100}%`;
  return (
    <div className={[styles.slider, className ?? ''].join(' ')}>
      {label && (
        <div className={styles.sliderHead}>
          <span>{label}</span>
          <span className={styles.readout}>{value}</span>
        </div>
      )}
      <div className={styles.rail}>
        <div className={styles.railTrack} />
        <div className={styles.railFill} style={{ width: pct }} />
        <input
          type="range"
          min={min}
          max={max}
          step={step}
          value={value}
          disabled={disabled}
          aria-label={a11y['aria-label']}
          onChange={(e) => onChange(Number(e.target.value))}
          className={styles.range}
        />
        <div className={styles.thumb} style={{ left: pct }} />
      </div>
    </div>
  );
}
