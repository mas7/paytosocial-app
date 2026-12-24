import Link from 'next/link';

import styles from './ds.module.css';

/** Compact legal footer: copyright + Privacy / Terms / Contact. */
export default function SiteFooter({ className }: { className?: string }) {
  return (
    <div className={[styles.footer, className ?? ''].join(' ')}>
      <span>© {new Date().getFullYear()} PayToSocial FZ-LLC</span>
      <span className={styles.footerLinks}>
        <Link href="/privacy">Privacy</Link>
        <Link href="/terms">Terms</Link>
        <Link href="/contact">Contact</Link>
      </span>
    </div>
  );
}
