'use client';

import {
  PLATFORM_COLORS,
  type PlatformKey,
  platformLogo,
} from '@/components/sections/hero-plan/platforms';

import type { AuthVariant } from './AuthShell';
import styles from './auth.module.css';

/** Right-hand "paper stage" with floating product fragments (decorative). */
const COPY = {
  'sign-in': {
    meta: 'while you were away',
    copy: 'Two posts published overnight and LinkedIn is your best channel this week. Want the summary when you’re in?',
    cta: 'Show me',
  },
  'sign-up': {
    meta: 'ready when you are',
    copy: 'Once you’re in, tell me your networks and I’ll connect them, invite your team and draft the first post.',
    cta: 'Start with a sentence',
  },
  invite: {
    meta: 'for Jonas',
    copy: 'You’ll land in Acme Studio’s calendar. Two posts are waiting for a second pair of eyes before Friday.',
    cta: 'Open the calendar',
  },
  'not-found': {
    meta: 'lost?',
    copy: 'That link points nowhere I can find. Your last three posts are still exactly where you left them.',
    cta: 'Take me back',
  },
};

const DAYS = ['MON 14', 'TUE 15', 'WED 16', 'THU 17', 'FRI 18', 'SAT 19', 'SUN 20'];
const CHIPS: [number, PlatformKey][] = [
  [0, 'x'],
  [0, 'li'],
  [1, 'ig'],
  [2, 'x'],
  [2, 'fb'],
  [3, 'li'],
  [4, 'yt'],
  [4, 'x'],
  [5, 'sc'],
];

export default function AuthStage({ variant }: { variant: AuthVariant }) {
  const copy = COPY[variant];

  return (
    <div className={styles.stage} aria-hidden="true" data-testid="auth-stage">
      <svg className={styles.grain}>
        <filter id="authGrain">
          <feTurbulence
            type="fractalNoise"
            baseFrequency=".9"
            numOctaves="2"
            stitchTiles="stitch"
          />
          <feColorMatrix values="0 0 0 0 0 0 0 0 0 0 0 0 0 0 0 0 0 0 .9 0" />
        </filter>
        <rect width="100%" height="100%" filter="url(#authGrain)" />
      </svg>
      <div className={styles.dots} />
      <div className={styles.stageInner}>
        <div className={styles.assistantCard}>
          <div className={styles.assistantHead}>
            <span className={styles.sparkle}>
              <svg width="12" height="12" viewBox="0 0 16 16" fill="currentColor">
                <path d="M8 1l1.8 4.7L14.5 7.5l-4.7 1.8L8 14l-1.8-4.7L1.5 7.5l4.7-1.8z" />
              </svg>
            </span>
            <span className={styles.assistantTitle}>Assistant</span>
            <span>{copy.meta}</span>
          </div>
          <div className={styles.assistantCopy}>{copy.copy}</div>
          <div className={styles.chipRow}>
            <span className={styles.chipPrimary}>{copy.cta}</span>
            <span className={styles.chipGhost}>Not now</span>
          </div>
        </div>

        <div className={styles.postCard}>
          <span className={styles.avatar}>AS</span>
          <div className={styles.postBody}>
            <div className={styles.postMeta}>
              <b style={{ fontWeight: 700 }}>Acme Studio</b>
              <span className={styles.postHandle}>@acme · 2h</span>
              <span className={styles.xMark}>{platformLogo('x')}</span>
            </div>
            <div className={styles.postText}>
              Three lessons from Q3: ship smaller, talk to customers weekly, never pay for tools you
              don&apos;t use.
            </div>
            <div className={styles.postImage} />
            <div className={styles.postStat}>PUBLISHED · 8.9K IMPRESSIONS</div>
          </div>
        </div>

        <div className={styles.calStrip}>
          {DAYS.map((label, i) => (
            <div key={label} className={styles.calDay}>
              <span className={`${styles.calLabel} ${i === 2 ? styles.calLabelToday : ''}`}>
                {label}
              </span>
              <div className={styles.calChips}>
                {CHIPS.filter((c) => c[0] === i).map(([, k], j) => (
                  <span
                    key={j}
                    className={styles.calChip}
                    style={{
                      background: PLATFORM_COLORS[k],
                      color: k === 'sc' ? 'var(--ink-900)' : 'var(--white)',
                    }}
                  >
                    <span className={styles.calChipMark}>
                      {platformLogo(k, undefined, '100%')}
                    </span>
                    <span className={styles.calChipTime}>09:00</span>
                  </span>
                ))}
              </div>
            </div>
          ))}
        </div>

        <div className={styles.stageFooter}>
          <span>ACME STUDIO · WEEK 38</span>
          <span>9 / 9 CONNECTED</span>
        </div>
      </div>
    </div>
  );
}
