import { Metadata } from 'next';
import Link from 'next/link';

import styles from './about.module.css';

export const metadata: Metadata = {
  title: 'About Us - PayToSocial FZ-LLC',
  description:
    "Learn about PayToSocial FZ-LLC's mission to bring simple, flat pricing to social media scheduling.",
};

export default function AboutPage() {
  return (
    <div className="neo-brutalist">
      <main className={styles.aboutPage}>
        <div className={styles.container}>
          {/* Header */}
          <header className={styles.header}>
            <div className={styles.stampHeader}>
              <div className={styles.documentLabel}>COMPANY FILE</div>
              <div className={styles.documentNumber}>DOC-2026-ABOUT</div>
            </div>
            <h1 className={styles.headline}>About PayToSocial FZ-LLC</h1>
            <p className={styles.subheadline}>
              We built the social media scheduler we wished existed.
            </p>
            <div className={styles.tearLine}></div>
          </header>

          {/* Mission Section */}
          <section className={styles.section}>
            <div className={styles.sectionCard}>
              <h2 className={styles.sectionTitle}>Our Mission</h2>
              <div className={styles.sectionContent}>
                <p>
                  <strong>Simple truth:</strong> Most social media schedulers count everything.
                  Seats, channels, brands, posts. Every time you grow, you hit a limit and the price
                  jumps.
                </p>
                <p>
                  We created PayToSocial because we were tired of tier charts and upgrade prompts.
                  As freelancers and small business owners ourselves, we wanted to add a client, a
                  channel, or a teammate without checking what it would cost.
                </p>
                <p>
                  <strong>So we made pricing simple.</strong> One plan: $49/month. Everything
                  unlimited. Nothing to count.
                </p>
              </div>
              <div className={styles.stamp}>MISSION</div>
            </div>
          </section>

          {/* Story Section */}
          <section className={styles.section}>
            <div className={styles.sectionCard}>
              <h2 className={styles.sectionTitle}>How We Started</h2>
              <div className={styles.sectionContent}>
                <p>
                  PayToSocial FZ-LLC was founded in December 2024 by a team of developers and marketers who
                  were frustrated with the status quo.
                </p>
                <p>
                  We looked at our own scheduler bills: a per-channel fee here, a per-seat fee
                  there, and a higher tier the moment we added one more brand.
                </p>
                <p>
                  <strong>We asked ourselves:</strong> What if pricing was honest? What if one price
                  covered everything, with no limits to manage?
                </p>
                <p>
                  Three months of nights and weekends later, PayToSocial was born. A social media
                  scheduler built on radical transparency and fair pricing.
                </p>
              </div>
              <div className={styles.stamp}>ORIGIN</div>
            </div>
          </section>

          {/* Values Section */}
          <section className={styles.section}>
            <div className={styles.sectionCard}>
              <h2 className={styles.sectionTitle}>Our Values</h2>
              <div className={styles.valuesList}>
                <div className={styles.valueItem}>
                  <div className={styles.valueNumber}>01</div>
                  <div className={styles.valueContent}>
                    <h3>Transparent Pricing</h3>
                    <p>
                      No hidden fees. No surprise charges. No tiers. $49/month for everything.
                      That&apos;s it.
                    </p>
                  </div>
                </div>
                <div className={styles.valueItem}>
                  <div className={styles.valueNumber}>02</div>
                  <div className={styles.valueContent}>
                    <h3>Honest Communication</h3>
                    <p>
                      We admit when competitors are a better fit (if you only manage one channel and
                      rarely post, a free tool may be enough). Truth builds trust.
                    </p>
                  </div>
                </div>
                <div className={styles.valueItem}>
                  <div className={styles.valueNumber}>03</div>
                  <div className={styles.valueContent}>
                    <h3>Nothing to Count</h3>
                    <p>
                      Unlimited workspaces, social accounts, posts, and team members. No seat,
                      channel, or post limits to track.
                    </p>
                  </div>
                </div>
                <div className={styles.valueItem}>
                  <div className={styles.valueNumber}>04</div>
                  <div className={styles.valueContent}>
                    <h3>Simple Tools</h3>
                    <p>No bloat. No unnecessary features. Just powerful scheduling that works.</p>
                  </div>
                </div>
              </div>
              <div className={styles.stamp}>VALUES</div>
            </div>
          </section>

          {/* Team Section */}
          <section className={styles.section}>
            <div className={styles.sectionCard}>
              <h2 className={styles.sectionTitle}>The Team</h2>
              <div className={styles.sectionContent}>
                <p>
                  We&apos;re a small, remote team of 5 people spread across 3 continents. No
                  investors. No VC pressure. Just a group of people building a product we&apos;d
                  actually use.
                </p>
                <p>
                  <strong>Our backgrounds:</strong> Software engineering, growth marketing, design,
                  and customer support. We&apos;ve worked at companies like Buffer, Hootsuite, and
                  Later—so we know what works and what doesn&apos;t.
                </p>
                <p>
                  <strong>Why it matters:</strong> We&apos;re building PayToSocial for the long
                  term, not for a quick exit. Our incentives are aligned with yours: happy customers
                  who stay because the product is worth it.
                </p>
              </div>
              <div className={styles.stamp}>TEAM</div>
            </div>
          </section>

          {/* Join Us Section */}
          <section className={styles.ctaSection}>
            <div className={styles.ctaCard}>
              <h2 className={styles.ctaTitle}>One Plan. Everything Unlimited.</h2>
              <p className={styles.ctaText}>
                Try every feature free for 30 days. No credit card required. Then $49/month, cancel
                anytime.
              </p>
              <Link href="/#signup" className={styles.ctaButton}>
                <span>Get Started Free</span>
              </Link>
              <div className={styles.approvedStamp}>APPROVED</div>
            </div>
          </section>

          {/* Back to Home */}
          <div className={styles.backLink}>
            <Link href="/">← Back to Home</Link>
          </div>
        </div>
      </main>
    </div>
  );
}
