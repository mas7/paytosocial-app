import styles from '../composer.module.css';
import { type PreviewProps, RichText, bare } from './shared';

/** Pinterest pin (not in the artboard): 2:3 rounded image, title = first line, description, pinner row, Save. */
export default function PinterestPreview({ text, media, account }: PreviewProps) {
  const first = media[0];
  const [title, ...rest] = text.split('\n');
  return (
    <div className={styles.pvPi}>
      <div
        className={styles.pvPiImage}
        style={first ? { backgroundImage: `url(${first.url})` } : undefined}
      >
        {!first && (
          <span className={styles.pvPiEmpty}>
            Pinterest requires an image.
            <br />
            Add one to publish.
          </span>
        )}
        <span className={styles.pvPiSave}>Save</span>
      </div>
      <div className={styles.pvPiBody}>
        <div className={styles.pvPiTitle}>
          {title || <span style={{ opacity: 0.45 }}>Pin title (first line of your post)</span>}
        </div>
        {rest.length > 0 && (
          <div className={styles.pvPiDesc}>
            <RichText text={rest.join('\n').trim()} color="#E60023" />
          </div>
        )}
        <div className={styles.pvPiUser}>
          <span className={styles.pvAvatar} style={{ width: 32, height: 32, fontSize: 11 }}>
            {account.initials}
          </span>
          <span style={{ fontWeight: 500 }}>{account.displayName}</span>
          <span style={{ color: '#767676' }}>· {bare(account.handle)}</span>
        </div>
      </div>
    </div>
  );
}
