import styles from '../composer.module.css';
import { type PreviewProps, RichText, bare } from './shared';

/** Snapchat Public Profile story (not in the artboard): 9:16 frame, profile row, caption, story progress bar. */
export default function SnapchatPreview({ text, media, account }: PreviewProps) {
  const first = media[0];
  return (
    <div
      className={styles.pvSc}
      style={first ? { backgroundImage: `url(${first.url})` } : undefined}
    >
      <div className={styles.pvTtShade} />
      <div className={styles.pvScBar}>
        <span />
      </div>
      <div className={styles.pvScHead}>
        <span
          className={styles.pvAvatar}
          style={{ width: 32, height: 32, fontSize: 11, background: '#FFFC00', color: '#0F172A' }}
        >
          {account.initials}
        </span>
        <div style={{ lineHeight: 1.25, minWidth: 0 }}>
          <div style={{ fontSize: 14, fontWeight: 700 }}>{bare(account.handle)}</div>
          <div style={{ fontSize: 11, opacity: 0.8 }}>Public Profile · Story</div>
        </div>
      </div>
      {!first && (
        <div className={styles.pvTtEmpty}>
          Snapchat requires an image or video.
          <br />
          Add one to publish.
        </div>
      )}
      <div className={styles.pvScCaption}>
        <RichText text={text} color="#fff" placeholder="Add a caption…" />
      </div>
    </div>
  );
}
