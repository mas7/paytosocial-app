import { Brand, SiteFooter } from '@/components/ds';

import AuthStage from './AuthStage';
import styles from './auth.module.css';

export type AuthVariant = 'sign-in' | 'sign-up' | 'invite' | 'not-found';

export default function AuthShell({
  variant,
  children,
}: {
  variant: AuthVariant;
  children: React.ReactNode;
}) {
  return (
    <main className={styles.shell}>
      <section className={styles.panel} aria-label="PayToSocial account">
        <div className={styles.brandRow}>
          <Brand />
        </div>
        <div className={styles.center}>{children}</div>
        <SiteFooter />
      </section>
      <AuthStage variant={variant} />
    </main>
  );
}
