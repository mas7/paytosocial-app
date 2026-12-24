import styles from '../composer.module.css';
import { Dots, Globe, MediaGrid, type PreviewProps, RichText, when } from './shared';

const ACTIONS: [string, string][] = [
  [
    'Like',
    'M7 22H4a2 2 0 01-2-2v-7a2 2 0 012-2h3M7 22V11m0 11h9.28a2 2 0 001.97-1.66l1.38-8A2 2 0 0017.66 9H13V5a3 3 0 00-3-3l-3 9',
  ],
  [
    'Comment',
    'M21 11.5a8.38 8.38 0 01-.9 3.8 8.5 8.5 0 01-7.6 4.7 8.38 8.38 0 01-3.8-.9L3 21l1.9-5.7a8.38 8.38 0 01-.9-3.8 8.5 8.5 0 014.7-7.6 8.38 8.38 0 013.8-.9h.5a8.48 8.48 0 018 8v.5z',
  ],
  ['Share', 'M4 12v8a2 2 0 002 2h12a2 2 0 002-2v-8M16 6l-4-4-4 4M12 2v13'],
];

/** Facebook Page post: the Page channel's name, time · globe, edge-to-edge media. */
export default function FacebookPreview({ text, media, account, date }: PreviewProps) {
  const name = account.displayName;
  return (
    <div className={styles.pvFb}>
      <div className={styles.pvFbHead}>
        <span className={styles.pvAvatarDark} style={{ width: 40, height: 40, fontSize: 13 }}>
          {account.initials}
        </span>
        <div style={{ lineHeight: 1.3, flex: 1, minWidth: 0 }}>
          <div className={styles.pvFbName}>{name}</div>
          <div className={styles.pvFbSub}>
            {when(date, 'Just now')} · {Globe}
          </div>
        </div>
        <span style={{ color: '#65676B', display: 'flex' }}>
          <Dots size={20} />
        </span>
      </div>
      <div className={styles.pvFbText}>
        <RichText text={text} color="#216FDB" />
      </div>
      <MediaGrid media={media} layout="facebook" />
      <div className={styles.pvFbActions}>
        {ACTIONS.map(([label, d]) => (
          <span key={label}>
            <svg
              width="18"
              height="18"
              viewBox="0 0 24 24"
              fill="none"
              stroke="currentColor"
              strokeWidth="1.8"
              strokeLinejoin="round"
              aria-hidden="true"
            >
              <path d={d} />
            </svg>
            {label}
          </span>
        ))}
      </div>
    </div>
  );
}
