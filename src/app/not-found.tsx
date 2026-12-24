import Link from 'next/link';

import AuthShell from '@/app/auth/AuthShell';
import { Button } from '@/components/ds';

import styles from './auth/auth.module.css';

export default function NotFound() {
  return (
    <AuthShell variant="not-found">
      <div className={styles.card}>
        <div className={styles.notFoundCode}>404</div>
        <div className={styles.header}>
          <h1 className={styles.title}>This page didn&apos;t publish.</h1>
          <p className={styles.subtitle}>
            The link is wrong or the page it pointed to was deleted.
          </p>
        </div>
        <div className={styles.notFoundActions}>
          <Button href="/dashboard" size="lg">
            Go to dashboard
          </Button>
          <Button href="/contact" size="lg" variant="secondary">
            Contact support
          </Button>
        </div>
        <div className={styles.notFoundLinks}>
          <span>Looking for one of these?</span>
          <div>
            <Link href="/dashboard/calendar">Calendar</Link>
            <Link href="/dashboard/posts">Posts</Link>
            <Link href="/dashboard/accounts">Accounts</Link>
          </div>
        </div>
      </div>
    </AuthShell>
  );
}
