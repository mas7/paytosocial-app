'use client';

import Button from '../Button';
import styles from './composer.module.css';

export type PublishProgressStage = 'preparing' | 'publishing' | 'live' | 'failed';

interface Props {
  stage: PublishProgressStage;
  network: string;
  onCancel?: () => void;
}

const Tick = (
  <svg
    width="12"
    height="12"
    viewBox="0 0 10 10"
    fill="none"
    stroke="#fff"
    strokeWidth="1.8"
    aria-hidden="true"
  >
    <path d="M2 5l2.2 2.2L8 3" />
  </svg>
);

export default function PublishProgress({ stage, network, onCancel }: Props) {
  const labels =
    stage === 'failed'
      ? ['Prepared', `Failed on ${network}`, 'Not posted']
      : stage === 'preparing'
        ? ['Preparing post', `Publish to ${network}`, 'Live']
        : stage === 'publishing'
          ? ['Prepared', `Publishing to ${network}`, 'Live']
          : ['Prepared', `Published to ${network}`, 'Live'];
  const current = stage === 'preparing' ? 0 : stage === 'publishing' ? 1 : 2;

  return (
    <div className={styles.stages} aria-live="polite" aria-label={`Publish progress for ${network}`}>
      {labels.map((label, index) => {
        const done = stage === 'failed' ? index === 0 : index < current || stage === 'live';
        const active = stage === 'failed' ? index === 1 : index === current;
        return (
          <div key={label} style={{ display: 'contents' }}>
            <div
              className={`${styles.stage} ${done ? styles.stageDone : ''} ${active ? styles.stageActive : ''} ${stage === 'failed' && active ? styles.stageFailed : ''}`}
            >
              <span className={styles.stageDot}>{done && Tick}</span>
              <span className={styles.stageLabel}>{label}</span>
            </div>
            {index < labels.length - 1 && (
              <span className={`${styles.stageLine} ${done ? styles.stageLineFull : ''}`}>
                <span />
              </span>
            )}
          </div>
        );
      })}
      {onCancel && (
        <Button variant="secondary" size="sm" className={styles.cancel} onClick={onCancel}>
          Cancel
        </Button>
      )}
    </div>
  );
}
