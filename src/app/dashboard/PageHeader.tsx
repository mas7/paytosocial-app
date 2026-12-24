import type { ReactNode } from 'react';

import Banners from './Banners';
import styles from './shell.module.css';

/**
 * Page title row (24px title, 14px ink-500 subline, right-aligned actions) followed by the
 * workspace banners. First child of every dashboard page, so the title always leads the page
 * and alerts sit directly beneath it.
 */
export default function PageHeader({ title, subline, actions }: { title: ReactNode; subline?: ReactNode; actions?: ReactNode }) {
  return (
    <>
      <div className={styles.pageHead}>
        <div className={styles.pageHeadText}>
          <h1 className={styles.pageTitle}>{title}</h1>
          {subline && <div className={styles.pageSub}>{subline}</div>}
        </div>
        {actions && <div className={styles.pageActions}>{actions}</div>}
      </div>
      <Banners />
    </>
  );
}
