'use client';

import styles from './assistant.module.css';

const ALL = [
  "What's scheduled this week?",
  'Schedule a LinkedIn post Friday 09:00 about the Q3 lessons',
  'Draft a post announcing our new feature',
  'How do I connect Instagram?',
];
const READ_ONLY = ["What's scheduled this week?", 'How do I invite my team?'];

/** Suggestion chips shown while the thread is empty. Viewers only get questions. */
export default function QuickActions({ onPick, readOnly }: { onPick: (text: string) => void; readOnly: boolean }) {
  return (
    <>
      <div className={styles.chips}>
        {(readOnly ? READ_ONLY : ALL).map((t) => (
          <button key={t} type="button" className={styles.chip} onClick={() => onPick(t)}>
            {t}
          </button>
        ))}
      </div>
      {readOnly && <div className={styles.note}>Read-only role · ask the assistant questions about what&apos;s queued.</div>}
    </>
  );
}
