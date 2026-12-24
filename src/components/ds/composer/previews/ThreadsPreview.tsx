import styles from '../composer.module.css';
import { Dots, type PreviewProps, RichText, bare, when } from './shared';

/** Threads post: 36px avatar, handle + time, 4:5 media strip, like/reply/repost/share row. */
export default function ThreadsPreview({ text, media, account, date }: PreviewProps) {
  return (
    <div className={styles.pvTh}>
      <span
        className={styles.pvAvatar}
        style={{ width: 36, height: 36, fontSize: 12, fontWeight: 700 }}
      >
        {account.initials}
      </span>
      <div className={styles.pvBody} style={{ gap: 4 }}>
        <div className={styles.pvThHead}>
          <span style={{ fontWeight: 600 }}>{bare(account.handle)}</span>
          <span className={styles.pvThTime}>{when(date, 'now')}</span>
          <Dots />
        </div>
        <div className={styles.pvThText}>
          <RichText text={text} color="#0095F6" placeholder="Start a thread…" />
        </div>
        {media.length > 0 && (
          <div className={styles.pvThMedia}>
            {media.map((m) => (
              <div
                key={m.id}
                className={styles.pvThTile}
                style={{
                  width: media.length > 1 ? '75%' : '100%',
                  backgroundImage: `url(${m.url})`,
                }}
              />
            ))}
          </div>
        )}
        <div className={styles.pvThActions}>
          <svg
            width="20"
            height="20"
            viewBox="0 0 24 24"
            fill="none"
            stroke="currentColor"
            strokeWidth="2"
            aria-hidden="true"
          >
            <path d="M16.792 3.904A4.989 4.989 0 0121.5 9.122c0 3.072-2.652 4.959-5.197 7.222-2.512 2.243-3.865 3.469-4.303 3.752-.477-.309-2.143-1.823-4.303-3.752C5.141 14.072 2.5 12.167 2.5 9.122a4.989 4.989 0 014.708-5.218 4.21 4.21 0 013.675 1.941c.84 1.175.98 1.763 1.12 1.763s.278-.588 1.11-1.766a4.17 4.17 0 013.679-1.938z" />
          </svg>
          <svg
            width="20"
            height="20"
            viewBox="0 0 24 24"
            fill="none"
            stroke="currentColor"
            strokeWidth="2"
            strokeLinejoin="round"
            aria-hidden="true"
          >
            <path d="M20.656 17.008a9.993 9.993 0 10-3.59 3.615L22 22z" />
          </svg>
          <svg
            width="20"
            height="20"
            viewBox="0 0 24 24"
            fill="none"
            stroke="currentColor"
            strokeWidth="1.8"
            strokeLinecap="round"
            strokeLinejoin="round"
            aria-hidden="true"
          >
            <path d="M17 1l4 4-4 4M3 11V9a4 4 0 014-4h14M7 23l-4-4 4-4M21 13v2a4 4 0 01-4 4H3" />
          </svg>
          <svg
            width="20"
            height="20"
            viewBox="0 0 24 24"
            fill="none"
            stroke="currentColor"
            strokeWidth="2"
            strokeLinejoin="round"
            aria-hidden="true"
          >
            <path d="M22 3L9.218 10.083M11.698 20.334L22 3.001H2l7.218 7.084 2.48 10.249z" />
          </svg>
        </div>
      </div>
    </div>
  );
}
