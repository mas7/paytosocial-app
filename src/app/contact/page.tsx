import { Metadata } from 'next';

import { Badge, Card, SiteFooter, SiteHeader } from '@/components/ds';

import ContactForm from './ContactForm';
import styles from './contact.module.css';

export const metadata: Metadata = {
  title: 'Contact - PayToSocial',
  description: 'Questions, support, billing or partnerships. We reply within 24 hours on business days.',
};

const SOCIAL = [
  ['X', 'https://twitter.com/paytosocial'],
  ['LinkedIn', 'https://linkedin.com/company/paytosocial'],
  ['GitHub', 'https://github.com/paytosocial'],
];

export default function ContactPage() {
  return (
    <div className={styles.page}>
      <SiteHeader bordered />
      <main className={styles.main}>
        <header className={styles.header}>
          <div className={styles.eyebrow}>
            <span>CONTACT</span>
            <Badge tone="success" mono>
              24h reply
            </Badge>
          </div>
          <h1 className={styles.title}>Get in touch.</h1>
          <p className={styles.lead}>
            Questions, a failed post, a billing line you don&apos;t recognise, or an idea for the roadmap. A person
            reads every message.
          </p>
        </header>

        <div className={styles.grid}>
          <ContactForm />

          <aside className={styles.aside}>
            <Card>
              <div className={styles.cardLabel}>EMAIL</div>
              <div className={styles.rows}>
                <div className={styles.row}>
                  <span className={styles.rowLabel}>General</span>
                  <a href="mailto:hello@paytosocial.com" className={styles.mono}>
                    hello@paytosocial.com
                  </a>
                </div>
                <div className={styles.row}>
                  <span className={styles.rowLabel}>Support</span>
                  <a href="mailto:support@paytosocial.com" className={styles.mono}>
                    support@paytosocial.com
                  </a>
                </div>
                <div className={styles.row}>
                  <span className={styles.rowLabel}>Legal &amp; privacy</span>
                  <a href="mailto:legal@paytosocial.com" className={styles.mono}>
                    legal@paytosocial.com
                  </a>
                </div>
              </div>
            </Card>

            <Card>
              <div className={styles.cardLabel}>RESPONSE TIME</div>
              <div className={styles.stat}>
                <span className={`ds-mono-num ${styles.statValue}`}>24</span>
                <span className={styles.statUnit}>hours</span>
              </div>
              <p className={styles.cardText}>
                Typical reply during business days, Mon–Fri. Failed publishes and billing issues go first.
              </p>
            </Card>

            <Card>
              <div className={styles.cardLabel}>FOLLOW</div>
              <div className={styles.rows}>
                {SOCIAL.map(([label, href]) => (
                  <a key={label} href={href} target="_blank" rel="noopener noreferrer" className={styles.social}>
                    <span>{label}</span>
                    <svg width="12" height="12" viewBox="0 0 16 16" fill="none" stroke="currentColor" strokeWidth="1.8">
                      <path d="M5 11l6-6M6 5h5v5" />
                    </svg>
                  </a>
                ))}
              </div>
            </Card>

            <Card soft>
              <div className={styles.cardLabel}>MAIL</div>
              <p className={styles.cardText}>
                PayToSocial FZ-LLC
                <br />
                123 Tech Street
                <br />
                San Francisco, CA 94105
              </p>
            </Card>
          </aside>
        </div>
      </main>
      <SiteFooter className={styles.footer} />
    </div>
  );
}
