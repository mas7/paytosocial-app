import styles from './stepper.module.css';

/** Horizontal step indicator: done (brand tick) · current (brand ring) · upcoming (hairline). */
export default function Stepper({ steps, current }: { steps: string[]; current: number }) {
  return (
    <ol className={styles.stepper} aria-label="Progress">
      {steps.map((label, i) => {
        const state = i < current ? styles.done : i === current ? styles.current : '';
        return (
          <li key={label} className={`${styles.step} ${state}`} aria-current={i === current ? 'step' : undefined}>
            <span className={styles.dot} aria-hidden="true">
              {i < current ? (
                <svg width="10" height="10" viewBox="0 0 10 10" fill="none" stroke="currentColor" strokeWidth="1.8">
                  <path d="M2 5l2.2 2.2L8 3" />
                </svg>
              ) : (
                i + 1
              )}
            </span>
            <span className={styles.label}>{label}</span>
            {i < steps.length - 1 && <span className={styles.line} aria-hidden="true" />}
          </li>
        );
      })}
    </ol>
  );
}
