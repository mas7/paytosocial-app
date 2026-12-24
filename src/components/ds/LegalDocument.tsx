import type { ReactNode } from 'react';

import Badge from './Badge';
import Card from './Card';
import SiteFooter from './SiteFooter';
import SiteHeader from './SiteHeader';
import styles from './ds.module.css';

export interface LegalSection {
  id: string;
  title: string;
  children: ReactNode;
}

interface Props {
  /** Mono eyebrow, e.g. "LEGAL · TERMS-2026-001" */
  reference: string;
  title: string;
  updated: string;
  /** Opening paragraphs shown at body-lg. */
  lead: ReactNode;
  /** TL;DR bullets. */
  summary: ReactNode[];
  sections: LegalSection[];
  contact: { email: string; team: string; address: string[]; stamp: string };
}

/**
 * Long-form legal page (Terms, Privacy): site header, sticky section index,
 * summary card, numbered sections in prose style, contact card, footer.
 */
export default function LegalDocument({ reference, title, updated, lead, summary, sections, contact }: Props) {
  return (
    <div className={styles.legalPage}>
      <SiteHeader bordered />
      <main className={styles.legalMain}>
        <nav className={styles.toc} aria-label="Sections">
          <span className={styles.tocLabel}>ON THIS PAGE</span>
          {sections.map((s, i) => (
            <a key={s.id} href={`#${s.id}`} className={styles.tocLink}>
              <span className={styles.tocNum}>{String(i + 1).padStart(2, '0')}</span>
              <span>{s.title}</span>
            </a>
          ))}
          <a href="#contact" className={styles.tocLink}>
            <span className={styles.tocNum}>—</span>
            <span>Contact</span>
          </a>
        </nav>

        <article className={styles.legalBody}>
          <header>
            <div className={styles.eyebrow}>
              <span>{reference}</span>
              <Badge tone="brand" mono>
                {contact.stamp}
              </Badge>
            </div>
            <h1 className={styles.title}>{title}</h1>
            <p className={styles.updated}>
              Last updated <span>{updated}</span>
            </p>
          </header>

          <Card soft>
            <h2 className={styles.summaryTitle}>
              The short version
              <Badge mono>TL;DR</Badge>
            </h2>
            <ul className={styles.summaryList}>
              {summary.map((item, i) => (
                <li key={i}>{item}</li>
              ))}
            </ul>
          </Card>

          <Card>
            <div className={`${styles.prose} ${styles.lead}`}>{lead}</div>
          </Card>

          {sections.map((s, i) => (
            <Card key={s.id} id={s.id} className={styles.section}>
              <div className={styles.sectionHead}>
                <span className={styles.sectionNum}>{String(i + 1).padStart(2, '0')}</span>
                <h2 className={styles.sectionTitle}>{s.title}</h2>
              </div>
              <div className={styles.prose}>{s.children}</div>
            </Card>
          ))}

          <Card id="contact" className={styles.section}>
            <div className={styles.sectionHead}>
              <span className={styles.sectionNum}>—</span>
              <h2 className={styles.sectionTitle}>Questions?</h2>
            </div>
            <div className={styles.contactGrid}>
              <div>
                <span className={styles.contactLabel}>EMAIL</span>
                <a href={`mailto:${contact.email}`}>{contact.email}</a>
              </div>
              <div>
                <span className={styles.contactLabel}>MAIL</span>
                {contact.team}
                <br />
                {contact.address.map((line) => (
                  <span key={line}>
                    {line}
                    <br />
                  </span>
                ))}
              </div>
            </div>
          </Card>
        </article>
      </main>
      <SiteFooter className={styles.legalFooter} />
    </div>
  );
}
