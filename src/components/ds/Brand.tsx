import Link from 'next/link';

import styles from './ds.module.css';

/** Logo mark + wordmark, linking home. */
export default function Brand({ href = '/' }: { href?: string }) {
  return (
    <Link href={href} className={styles.brand} aria-label="PayToSocial home">
      <span className={styles.logoBox} aria-hidden="true">
        P
      </span>
      <span className={styles.wordmark}>PayToSocial</span>
    </Link>
  );
}
