import styles from './data.module.css';

interface Props {
  value: number;
  max: number;
  size?: number;
  label: string;
}

export default function ProgressRing({ value, max, size = 44, label }: Props) {
  const boundedMax = Math.max(0, max);
  const boundedValue = Math.min(boundedMax, Math.max(0, value));
  const radius = (size - 6) / 2;
  const circumference = 2 * Math.PI * radius;
  const ratio = boundedMax ? boundedValue / boundedMax : 0;

  return (
    <svg
      width={size}
      height={size}
      viewBox={`0 0 ${size} ${size}`}
      className={styles.progressRing}
      role="progressbar"
      aria-label={label}
      aria-valuemin={0}
      aria-valuemax={boundedMax}
      aria-valuenow={boundedValue}
    >
      <circle
        cx={size / 2}
        cy={size / 2}
        r={radius}
        fill="none"
        stroke="var(--surface-100)"
        strokeWidth="6"
      />
      <circle
        cx={size / 2}
        cy={size / 2}
        r={radius}
        fill="none"
        stroke={boundedValue > 0 ? 'var(--success)' : 'var(--ink-400)'}
        strokeWidth="6"
        strokeLinecap="round"
        strokeDasharray={circumference}
        strokeDashoffset={circumference * (1 - ratio)}
        transform={`rotate(-90 ${size / 2} ${size / 2})`}
      />
    </svg>
  );
}
