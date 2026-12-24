import styles from '../composer.module.css';
import { Dots, type PreviewProps, RichText, bare } from './shared';

const LONG = new Intl.DateTimeFormat('en-US', { month: 'long', day: 'numeric' });

const Heart = (
  <svg
    width="24"
    height="24"
    viewBox="0 0 24 24"
    fill="none"
    stroke="currentColor"
    strokeWidth="2"
    aria-hidden="true"
  >
    <path d="M16.792 3.904A4.989 4.989 0 0121.5 9.122c0 3.072-2.652 4.959-5.197 7.222-2.512 2.243-3.865 3.469-4.303 3.752-.477-.309-2.143-1.823-4.303-3.752C5.141 14.072 2.5 12.167 2.5 9.122a4.989 4.989 0 014.708-5.218 4.21 4.21 0 013.675 1.941c.84 1.175.98 1.763 1.12 1.763s.278-.588 1.11-1.766a4.17 4.17 0 013.679-1.938z" />
  </svg>
);
const Comment = (
  <svg
    width="24"
    height="24"
    viewBox="0 0 24 24"
    fill="none"
    stroke="currentColor"
    strokeWidth="2"
    strokeLinejoin="round"
    aria-hidden="true"
  >
    <path d="M20.656 17.008a9.993 9.993 0 10-3.59 3.615L22 22z" />
  </svg>
);
const Send = (
  <svg
    width="24"
    height="24"
    viewBox="0 0 24 24"
    fill="none"
    stroke="currentColor"
    strokeWidth="2"
    strokeLinejoin="round"
    aria-hidden="true"
  >
    <path d="M22 3L9.218 10.083M11.698 20.334L22 3.001H2l7.218 7.084 2.48 10.249z" />
  </svg>
);
const Save = (
  <svg
    width="24"
    height="24"
    viewBox="0 0 24 24"
    fill="none"
    stroke="currentColor"
    strokeWidth="2"
    strokeLinejoin="round"
    aria-hidden="true"
  >
    <path d="M20 21l-8-7.3-8 7.3V3h16z" />
  </svg>
);

/** Instagram post: gradient-ring avatar, square/9:16 media (or the "requires media" placeholder), caption. */
export default function InstagramPreview({ text, media, account, date, settings }: PreviewProps) {
  const handle = bare(account.handle);
  const first = media[0];
  const tall = settings?.igType && settings.igType !== 'post';
  return (
    <div className={styles.pvIg}>
      <div className={styles.pvIgHead}>
        <span className={styles.pvIgRing}>
          <span className={styles.pvIgRingInner}>
            <span className={styles.pvAvatar} style={{ width: 26, height: 26, fontSize: 10 }}>
              {account.initials}
            </span>
          </span>
        </span>
        <div style={{ lineHeight: 1.25, flex: 1, minWidth: 0 }}>
          <div className={styles.pvIgName}>{handle}</div>
          <div className={styles.pvIgSub}>
            {settings?.igType === 'reel' ? 'Reel · Original audio' : account.sub}
          </div>
        </div>
        <Dots size={24} />
      </div>
      {first ? (
        <div
          className={styles.pvTile}
          style={{
            aspectRatio: tall ? '9 / 16' : '1 / 1',
            backgroundImage: `url(${first.url})`,
            backgroundColor: '#000',
          }}
        >
          {media.length > 1 && <span className={styles.pvIgCount}>1/{media.length}</span>}
        </div>
      ) : (
        <div className={styles.pvIgEmpty}>
          Instagram requires an image or video.
          <br />
          Add media to publish.
        </div>
      )}
      <div className={styles.pvIgBody}>
        <div className={styles.pvIgActions}>
          {Heart}
          {Comment}
          {Send}
          <span className={styles.pvIgDots}>
            {media.length > 1 &&
              media.map((m, i) => (
                <span
                  key={m.id}
                  style={{
                    width: 6,
                    height: 6,
                    borderRadius: '50%',
                    background: i ? '#DBDBDB' : '#0095F6',
                  }}
                />
              ))}
          </span>
          {Save}
        </div>
        <div style={{ fontSize: 14, fontWeight: 600 }}>Be the first to like this</div>
        <div className={styles.pvIgCaption}>
          <b style={{ fontWeight: 600 }}>{handle}</b>{' '}
          <RichText text={text} color="#00376B" placeholder="Write a caption…" />
        </div>
        <div style={{ fontSize: 12, color: '#737373' }}>Add a comment…</div>
        <div className={styles.pvIgTime}>{date ? LONG.format(date) : 'Just now'}</div>
      </div>
    </div>
  );
}
