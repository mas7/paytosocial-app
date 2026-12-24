import Sparkline from './Sparkline';
import styles from './charts.module.css';
import { ease } from './useChartClock';

const DELTA_CLS = { up: styles.deltaUp, down: styles.deltaDown, flat: '' };

interface Props {
  label: string;
  /** Numeric value; counts up with the clock. */
  value: number;
  /** Formatter for the displayed value; defaults to a rounded en-US integer. */
  format?: (n: number) => string;
  /** e.g. "+12%" */
  delta?: string;
  deltaTone?: 'up' | 'down' | 'flat';
  /** 12px ink-400 footer, e.g. "vs previous 30 days". */
  sub?: string;
  /** Sparkline series. */
  spark?: number[];
  progress?: number;
}

const fmtInt = (n: number) => Math.round(n).toLocaleString('en-US');

/** KPI tile: label + delta, 26px mono count-up value, sparkline, sub line. */
export default function StatTile({
  label,
  value,
  format = fmtInt,
  delta,
  deltaTone = 'flat',
  sub,
  spark,
  progress = 1,
}: Props) {
  return (
    <div className={styles.stat}>
      <div className={styles.statHead}>
        <span className={styles.statLabel}>{label}</span>
        {delta && (
          <span className={`${styles.statDelta} ${DELTA_CLS[deltaTone]}`}>
            {deltaTone === 'up' ? '↑' : deltaTone === 'down' ? '↓' : ''}
            {delta}
          </span>
        )}
      </div>
      <div className={styles.statRow}>
        <div className={styles.statValue}>{format(value * ease(progress))}</div>
        {spark && <Sparkline data={spark} progress={progress} />}
      </div>
      {sub && <div className={styles.statSub}>{sub}</div>}
    </div>
  );
}
