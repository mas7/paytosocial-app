import styles from './pickers.module.css';

export type FileStatus = 'uploading' | 'done' | 'error';

interface Props {
  name: string;
  status: FileStatus;
  /** Thumbnail image URL (44px square). */
  thumb?: string;
  /** Video duration overlay on the thumb, e.g. "0:42". */
  duration?: string;
  /** 0–100, uploading only. */
  progress?: number;
  /** Human size, e.g. "1.2 MB". */
  size?: string;
  /** Error message (error only), e.g. "Too large for Instagram (max 100 MB)". */
  error?: string;
  /** Shows the × button. */
  onRemove?: () => void;
}

/** Media attachment row: uploading (4px progress + mono "64% · 1.2 MB"), done (green size, ×), error (red). */
export default function FileRow({
  name,
  status,
  thumb,
  duration,
  progress = 0,
  size,
  error,
  onRemove,
}: Props) {
  const pct = Math.round(Math.max(0, Math.min(100, progress)));
  return (
    <div className={`${styles.fr} ${status === 'error' ? styles.frError : ''}`}>
      <div
        className={styles.frThumb}
        style={thumb && status !== 'error' ? { backgroundImage: `url(${thumb})` } : undefined}
        aria-hidden="true"
      >
        {status === 'error' ? '!' : duration}
      </div>
      <div className={styles.frBody}>
        <div className={styles.frName} title={name}>
          {name}
        </div>
        {status === 'uploading' && (
          <>
            <div
              className={styles.frTrack}
              role="progressbar"
              aria-valuenow={pct}
              aria-valuemin={0}
              aria-valuemax={100}
              aria-label={`Uploading ${name}`}
            >
              <div className={styles.frFill} style={{ width: `${pct}%` }} />
            </div>
            <div className={styles.frMeta}>
              {pct}%{size ? ` · ${size}` : ''}
            </div>
          </>
        )}
        {status === 'done' && (
          <div className={styles.frDone}>Uploaded{size ? ` · ${size}` : ''}</div>
        )}
        {status === 'error' && <div className={styles.frErrorMsg}>{error ?? 'Upload failed'}</div>}
      </div>
      {onRemove && (
        <button
          type="button"
          className={styles.frRemove}
          aria-label={`Remove ${name}`}
          onClick={onRemove}
        >
          ×
        </button>
      )}
    </div>
  );
}
