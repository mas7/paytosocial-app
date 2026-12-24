import styles from '../composer.module.css';
import { Dots, type PreviewProps, RichText, bare, when } from './shared';

/** YouTube watch card (not in the artboard): 16:9 video frame, title = first line, channel row, description. */
export default function YouTubePreview({ text, media, account, date }: PreviewProps) {
  const video = media.find((m) => m.video);
  const [title, ...rest] = text.split('\n');
  return (
    <div className={styles.pvYt}>
      <div
        className={styles.pvYtFrame}
        style={video ? { backgroundImage: `url(${video.url})` } : undefined}
      >
        {video ? (
          <>
            <span className={styles.pvYtPlay} />
            {video.duration && <span className={styles.pvDur}>{video.duration}</span>}
          </>
        ) : (
          <span className={styles.pvYtEmpty}>
            YouTube requires a video.
            <br />
            Add one to publish.
          </span>
        )}
      </div>
      <div className={styles.pvYtBody}>
        <div className={styles.pvYtTitle}>
          {title || <span style={{ opacity: 0.45 }}>Video title (first line of your post)</span>}
        </div>
        <div className={styles.pvYtMeta}>0 views · {when(date, 'Just now')}</div>
        <div className={styles.pvYtChannel}>
          <span className={styles.pvAvatarDark} style={{ width: 36, height: 36, fontSize: 12 }}>
            {account.initials}
          </span>
          <div style={{ flex: 1, minWidth: 0, lineHeight: 1.3 }}>
            <div style={{ fontSize: 14, fontWeight: 500 }}>{account.displayName}</div>
            <div style={{ fontSize: 12, color: '#606060' }}>@{bare(account.handle)}</div>
          </div>
          <span className={styles.pvYtSub}>Subscribe</span>
          <Dots size={20} color="#606060" />
        </div>
        {rest.length > 0 && (
          <div className={styles.pvYtDesc}>
            <RichText text={rest.join('\n').trim()} color="#065FD4" />
          </div>
        )}
      </div>
    </div>
  );
}
