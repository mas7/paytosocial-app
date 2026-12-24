import styles from './data.module.css';

/** Workspace switcher tile: square dark initials, name, sub line, up/down chevron. */
export default function WorkspaceTile({
  initials,
  name,
  sub,
  onClick,
}: {
  initials: string;
  name: string;
  sub?: string;
  onClick?: () => void;
}) {
  return (
    <button type="button" className={styles.tile} onClick={onClick} aria-haspopup="listbox">
      <span className={styles.tileMark}>{initials}</span>
      <span className={styles.listBody}>
        <span className={styles.primary} style={{ display: 'block' }}>
          {name}
        </span>
        {sub && (
          <span className={styles.meta} style={{ display: 'block' }}>
            {sub}
          </span>
        )}
      </span>
      <svg
        width="14"
        height="14"
        viewBox="0 0 16 16"
        fill="none"
        stroke="currentColor"
        strokeWidth="1.8"
        aria-hidden="true"
      >
        <path d="M5 6l3-3 3 3M5 10l3 3 3-3" />
      </svg>
    </button>
  );
}
