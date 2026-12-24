'use client';

import { useState } from 'react';

import styles from '../composer.module.css';
import { Dots, Globe, MediaGrid, type PreviewProps, RichText, when } from './shared';

const MAX = 210;

const ACTIONS: [string, string][] = [
  [
    'Like',
    'M19.46 11l-3.91-3.91a7 7 0 01-1.69-2.74l-.49-1.47A2.76 2.76 0 0010.76 1 2.75 2.75 0 008 3.74v1.12a9.19 9.19 0 00.46 2.85L8.89 9H4.12A2.12 2.12 0 002 11.12a2.16 2.16 0 00.92 1.76A2.11 2.11 0 002 14.62a2.14 2.14 0 001.28 2 2 2 0 00-.28 1 2.12 2.12 0 002 2.12v.14A2.12 2.12 0 007.12 22h7.49a8.08 8.08 0 003.58-.84l.31-.16H21V11zM19 19h-1l-.73.37a6.14 6.14 0 01-2.69.63H7.72a1 1 0 01-1-.72l-.25-.87-.85-.41A1 1 0 015 17l.17-1-.76-.74A1 1 0 014.27 14l.66-1.09-.73-1.1a.49.49 0 01.08-.7.48.48 0 01.34-.11h7.05l-1.31-3.92A7 7 0 0110 4.86V3.75a.77.77 0 01.75-.75.75.75 0 01.71.51L12 5a9 9 0 002.13 3.5l4.5 4.5H19z',
  ],
  [
    'Comment',
    'M7 9h10v1H7zm0 4h7v-1H7zm16-2a6.78 6.78 0 01-2.84 5.61L12 22v-4H8A7 7 0 018 4h8a7 7 0 017 7zm-2 0a5 5 0 00-5-5H8a5 5 0 000 10h6v2.28L19 15a4.79 4.79 0 002-4z',
  ],
  [
    'Repost',
    'M13.96 5H6c-.55 0-1 .45-1 1v10H3V6c0-1.66 1.34-3 3-3h7.96L12 0h2.37L17 3.5 14.37 7H12l1.96-2zm-3.92 14H18c.55 0 1-.45 1-1V8h2v10c0 1.66-1.34 3-3 3h-7.96L12 24H9.63L7 20.5 9.63 17H12l-1.96 2z',
  ],
  ['Send', 'M21 3L0 10l7.66 4.26L16 8l-6.26 8.34L14 24l7-21z'],
];

/** LinkedIn post: the channel's name, 48px avatar (square for a Company page), headline, "…more" truncation at 210 chars. */
export default function LinkedInPreview({ text, media, account, date }: PreviewProps) {
  const [more, setMore] = useState(false);
  const org = account.organization;
  const truncated = !more && text.length > MAX;
  const shown = truncated ? text.slice(0, MAX).trimEnd() + '…' : text;
  return (
    <div className={styles.pvLi}>
      <div className={styles.pvLiHead}>
        <span
          className={styles.pvAvatarDark}
          style={{ width: 48, height: 48, fontSize: 14, borderRadius: org ? 4 : '50%' }}
        >
          {account.initials}
        </span>
        <div style={{ lineHeight: 1.3, flex: 1, minWidth: 0 }}>
          <div className={styles.pvLiName}>{account.displayName}</div>
          <div className={styles.pvLiSub}>{account.sub}</div>
          <div className={styles.pvLiSub} style={{ display: 'flex', alignItems: 'center', gap: 4 }}>
            {when(date, 'Just now')} · {Globe}
          </div>
        </div>
        <span style={{ color: 'rgba(0,0,0,.6)', flex: 'none', display: 'flex' }}>
          <Dots size={20} />
        </span>
      </div>
      <div className={styles.pvLiText}>
        <RichText text={shown} color="#0A66C2" />
        {text.length > MAX && (
          <span
            className={styles.pvLiMore}
            onClick={() => setMore((m) => !m)}
            role="button"
            tabIndex={0}
          >
            {' '}
            {more ? 'less' : 'more'}
          </span>
        )}
      </div>
      <MediaGrid media={media} layout="linkedin" />
      <div className={styles.pvLiActions}>
        {ACTIONS.map(([label, d]) => (
          <span key={label}>
            <svg width="16" height="16" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
              <path d={d} />
            </svg>
            {label}
          </span>
        ))}
      </div>
    </div>
  );
}
