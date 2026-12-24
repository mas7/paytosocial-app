import Link from 'next/link';
import type { CSSProperties } from 'react';

import Brand from './Brand';
import Button from './Button';
import styles from './ds.module.css';

/** Marketing header: brand left, sign-in + primary CTA right. */
export default function SiteHeader({
  bordered,
  style,
}: {
  /** White background with a bottom rule (content pages). Transparent otherwise (hero). */
  bordered?: boolean;
  style?: CSSProperties;
}) {
  return (
    <header className={[styles.header, bordered ? styles.headerBordered : ''].join(' ')} style={style}>
      <Brand />
      <div className={styles.headerActions}>
        <Link href="/auth/sign-in" className={styles.headerLink}>
          Sign in
        </Link>
        <Button href="/auth/sign-up">Start for free</Button>
      </div>
    </header>
  );
}
