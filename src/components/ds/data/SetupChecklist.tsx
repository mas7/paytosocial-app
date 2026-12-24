import type { ReactNode } from 'react';

import Card from '../Card';
import styles from './data.module.css';

export interface SetupChecklistStep {
  key: string;
  title: ReactNode;
  description: ReactNode;
  done: boolean;
  action?: ReactNode;
  counts?: boolean;
}

interface Props {
  title: ReactNode;
  description: ReactNode;
  steps: SetupChecklistStep[];
}

export default function SetupChecklist({ title, description, steps }: Props) {
  const counted = steps.filter((step) => step.counts !== false);
  const doneCount = counted.filter((step) => step.done).length;
  const percentage = counted.length ? (doneCount / counted.length) * 100 : 0;

  return (
    <Card className={styles.setupChecklist}>
      <div className={styles.setupIntro}>
        <div className={styles.setupTitle}>{title}</div>
        <div className={styles.setupCopy}>{description}</div>
        <div className={styles.setupBar}>
          <div
            className={styles.setupTrack}
            role="progressbar"
            aria-label="Setup progress"
            aria-valuemin={0}
            aria-valuemax={counted.length}
            aria-valuenow={doneCount}
          >
            <span style={{ width: `${percentage}%` }} />
          </div>
          <span className={styles.setupCount}>
            {doneCount} of {counted.length}
          </span>
        </div>
      </div>
      <div className={styles.setupSteps}>
        {steps.map((step, index) => (
          <div key={step.key} className={styles.setupStep}>
            <span className={`${styles.setupStepIcon} ${step.done ? styles.setupStepDone : ''}`}>
              {step.done ? '✓' : index + 1}
            </span>
            <span className={styles.setupStepText}>
              <span
                className={`${styles.setupStepTitle} ${step.done ? styles.setupStepTitleDone : ''}`}
              >
                {step.title}
              </span>
              <span className={styles.setupStepSub}>{step.description}</span>
            </span>
            {!step.done && step.action}
          </div>
        ))}
      </div>
    </Card>
  );
}
