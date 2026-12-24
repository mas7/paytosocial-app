import styles from '../composer.module.css';
import { type PreviewProps, RichText, bare } from './shared';

const SIDE: string[] = [
  'M12 21.35l-1.45-1.32C5.4 15.36 2 12.28 2 8.5 2 5.42 4.42 3 7.5 3c1.74 0 3.41.81 4.5 2.09C13.09 3.81 14.76 3 16.5 3 19.58 3 22 5.42 22 8.5c0 3.78-3.4 6.86-8.55 11.54L12 21.35z',
  'M12 2C6.48 2 2 5.92 2 10.75c0 2.6 1.3 4.94 3.38 6.56L4.5 22l4.6-2.3c.93.22 1.9.34 2.9.34 5.52 0 10-3.92 10-8.75S17.52 2 12 2z',
  'M17 3H7a2 2 0 00-2 2v16l7-3 7 3V5a2 2 0 00-2-2z',
  'M14 4l8 7-8 7v-4.5C8.5 13.5 5 15 2.5 19c.5-6 4-11 11.5-11.5V4z',
];
const NOTE = 'M12 3v10.55A4 4 0 1014 17V7h4V3h-6z';

/** TikTok 9:16 frame: For You tabs, side rail (avatar, hearts, spinning disc), caption + sound line. */
export default function TikTokPreview({ text, media, account }: PreviewProps) {
  const video = media.find((m) => m.video);
  return (
    <div
      className={styles.pvTt}
      style={video ? { backgroundImage: `url(${video.url})` } : undefined}
    >
      <div className={styles.pvTtShade} />
      <div className={styles.pvTtTabs}>
        <span>Following</span>
        <span className={styles.pvTtTabOn}>For You</span>
      </div>
      {!video && (
        <div className={styles.pvTtEmpty}>
          TikTok requires a video.
          <br />
          Add one to publish.
        </div>
      )}
      <div className={styles.pvTtRail}>
        <span style={{ position: 'relative', width: 44, height: 44, marginBottom: 6 }}>
          <span
            className={styles.pvAvatar}
            style={{
              width: 44,
              height: 44,
              fontSize: 13,
              fontWeight: 700,
              border: '1.5px solid #fff',
            }}
          >
            {account.initials}
          </span>
          <span className={styles.pvTtPlus}>+</span>
        </span>
        {SIDE.map((d) => (
          <span key={d} className={styles.pvTtStat}>
            <svg width="30" height="30" viewBox="0 0 24 24" fill="#fff" aria-hidden="true">
              <path d={d} />
            </svg>
            0
          </span>
        ))}
        <span className={styles.pvTtDisc}>
          <svg width="12" height="12" viewBox="0 0 24 24" fill="#fff" aria-hidden="true">
            <path d={NOTE} />
          </svg>
        </span>
      </div>
      <div className={styles.pvTtCaption}>
        <div style={{ fontSize: 15, fontWeight: 700 }}>{account.handle}</div>
        <div className={styles.pvTtText}>
          <RichText text={text} color="#fff" placeholder="Describe your video…" />
        </div>
        <div className={styles.pvTtSound}>
          <svg width="12" height="12" viewBox="0 0 24 24" fill="#fff" aria-hidden="true">
            <path d={NOTE} />
          </svg>
          <span>original sound - {bare(account.handle)}</span>
        </div>
      </div>
    </div>
  );
}
