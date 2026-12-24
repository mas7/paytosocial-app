'use client';

import { useState } from 'react';

import {
  Accordion,
  Badge,
  Button,
  Card,
  InlineAlert,
  InstagramPreview,
  KeyValueList,
  LinkedInPreview,
  NumberInput,
  Pagination,
  PasswordInput,
  ProgressRing,
  PublishProgress,
  SetupChecklist,
  Stepper,
  TagInput,
  XPreview,
} from '@/components/ds';

import { SectionHeader } from './FoundationsShowcase';
import styles from './showcase.module.css';

const preview = {
  text: 'Stop paying per channel. PayToSocial is $49/month for everything — unlimited accounts, posts and team members. #socialmedia',
  media: [
    {
      id: 'office',
      url: 'https://images.unsplash.com/photo-1497366216548-37526070297c?w=800&q=80&auto=format&fit=crop',
    },
  ],
  account: {
    initials: 'AS',
    handle: '@acme',
    displayName: 'Acme Studio',
    sub: 'Software company · 2,431 followers',
  },
};

export default function ProductShowcase() {
  const [retries, setRetries] = useState(3);
  const [password, setPassword] = useState('everything-unlimited');
  const [tags, setTags] = useState(['launch', 'socialmedia']);
  const [motionKey, setMotionKey] = useState(0);
  const [page, setPage] = useState(1);

  return (
    <>
      <section id="more" className={styles.section}>
        <SectionHeader title="Stepper, accordion, tag input, number, password, progress ring, banner" />
        <div className={styles.productGrid3}>
          <div className={styles.productStack}>
            <Card className={styles.productCard}>
              <div className={styles.productLabel}>Stepper · connect Facebook</div>
              <Stepper steps={['Connect', 'Choose Page', 'Done']} current={1} />
              <div className={styles.productActions}>
                <Button variant="ghost" size="sm">
                  Back
                </Button>
                <Button size="sm">Continue</Button>
              </div>
            </Card>
            <Card className={styles.productCard}>
              <div className={styles.productLabel}>Progress ring · trial</div>
              <div className={styles.ringSample}>
                <ProgressRing value={12} max={30} size={72} label="Trial days left" />
                <div>
                  <div className={styles.ringValue}>
                    12<span>/30</span>
                  </div>
                  <div className={styles.caption}>trial days left</div>
                </div>
              </div>
            </Card>
          </div>

          <div className={styles.productStack}>
            <Card className={styles.productCard}>
              <div className={styles.productLabel}>Accordion · FAQ</div>
              <Accordion
                defaultOpen={0}
                items={[
                  {
                    q: 'How much does it cost?',
                    a: 'One plan: $49 a month. Workspaces, accounts, posts and team members are unlimited.',
                  },
                  {
                    q: 'Do I need a card for the trial?',
                    a: 'No. The 30-day trial is free and needs no card.',
                  },
                  {
                    q: 'Can I cancel anytime?',
                    a: 'Yes. Cancel from Billing and keep access until the end of the period.',
                  },
                ]}
              />
            </Card>
            <Card className={styles.productCard}>
              <div className={styles.productLabel}>Tag input · template tags</div>
              <TagInput
                values={tags}
                onChange={setTags}
                helper="Type and press Enter or comma to add."
              />
            </Card>
          </div>

          <div className={styles.productStack}>
            <Card className={styles.productCard}>
              <div className={styles.productLabel}>Number stepper · password</div>
              <NumberInput
                label="Retry attempts"
                value={retries}
                min={0}
                max={5}
                onChange={setRetries}
                helper="Between 0 and 5, with exponential backoff."
              />
              <PasswordInput
                id="catalog-password"
                label="Password"
                value={password}
                onChange={(event) => setPassword(event.target.value)}
                autoComplete="new-password"
              />
            </Card>
            <InlineAlert tone="blocking" action={{ label: 'Subscribe' }}>
              Your trial has ended. Subscribe to keep publishing — your drafts and schedules are
              safe.
            </InlineAlert>
            <InlineAlert tone="info">
              <b>Read-only.</b> You&apos;re a viewer in Loom &amp; Vine. Ask an admin for edit
              access.
            </InlineAlert>
          </div>
        </div>
      </section>

      <section id="marketing" className={styles.section}>
        <SectionHeader
          title="Marketing blocks"
          blurb="Pricing card, testimonial, feature row and auth card share the product system: same type, same buttons, larger sizes."
        />
        <div className={styles.productGrid3}>
          <Card className={`${styles.productCard} ${styles.pricingCard}`}>
            <div className={styles.productBetween}>
              <b>PayToSocial</b>
              <Badge tone="success">30 days free</Badge>
            </div>
            <div className={styles.marketingPrice}>
              $49 <span>/ month</span>
            </div>
            <p>Everything unlimited. One plan, no tiers, no add-ons. Cancel anytime.</p>
            <Button size="lg">Start free trial</Button>
            <div className={`${styles.caption} ${styles.center}`}>
              30 days free · No card required
            </div>
            <ul className={styles.featureList}>
              <li>All 9 platforms</li>
              <li>Unlimited workspaces, accounts and posts</li>
              <li>Unlimited team members</li>
              <li>Scheduling, templates and analytics</li>
            </ul>
          </Card>

          <div className={styles.productStack}>
            <Card className={styles.productCard}>
              <blockquote className={styles.quote}>
                “We run four client workspaces and post every day. One flat bill instead of four
                seat-based plans was an easy call.”
              </blockquote>
              <div className={styles.person}>
                <span>MK</span>
                <div>
                  <b>Maya Khan</b>
                  <small>Founder · Northbank Coffee</small>
                </div>
              </div>
            </Card>
            <Card className={styles.featureRow}>
              <span className={styles.featureMark}>$49</span>
              <div>
                <b>Everything unlimited</b>
                <p>Workspaces, accounts, posts and team members — no caps, no add-ons.</p>
              </div>
            </Card>
          </div>

          <Card className={`${styles.productCard} ${styles.authSample}`}>
            <div className={styles.authMark}>P</div>
            <div>
              <h3>Create your account</h3>
              <p>Start your 30-day free trial. No card required.</p>
            </div>
            <Button variant="secondary" size="lg">
              Continue with Google
            </Button>
            <div className={styles.authDivider}>or</div>
            <div className={styles.authFields}>
              <span>Email address</span>
              <span>Password</span>
            </div>
            <Button size="lg">Create account</Button>
            <small>By continuing, you agree to the Terms and Privacy Policy.</small>
          </Card>
        </div>
      </section>

      <section id="motion" className={styles.section}>
        <SectionHeader
          eyebrow="FOUNDATIONS"
          title="Motion"
          blurb="Fast and quiet. Overlays use a soft ease-out; state changes take 120ms; nothing bounces. Reduced motion drops transforms."
        />
        <Card className={styles.motionCard}>
          <div className={styles.productBetween}>
            <div className={styles.productLabel}>Replay the system motion</div>
            <Button variant="secondary" size="sm" onClick={() => setMotionKey((key) => key + 1)}>
              Replay
            </Button>
          </div>
          <div key={motionKey} className={styles.motionGrid}>
            <div className={styles.motionSample}>
              <span className={styles.motionPopover}>Popover · 140ms</span>
            </div>
            <div className={styles.motionSample}>
              <span className={styles.motionDrawer}>Drawer · 200ms</span>
            </div>
            <div className={styles.motionSample}>
              <span className={styles.motionState}>State · 120ms</span>
            </div>
          </div>
        </Card>
      </section>

      <section id="chrome" className={styles.section}>
        <SectionHeader
          title="App chrome"
          blurb="Sidebar navigation, workspace switcher, page header and spotlight search."
        />
        <div className={styles.chromeGrid}>
          <Card padded={false} className={styles.chromeFrame}>
            <aside className={styles.chromeSidebar}>
              <div className={styles.chromeBrand}>P</div>
              <b>PayToSocial</b>
              {['Home', 'Posts', 'Calendar', 'Accounts', 'Analytics'].map((item) => (
                <span key={item} className={item === 'Posts' ? styles.chromeActive : ''}>
                  {item}
                </span>
              ))}
            </aside>
            <div className={styles.chromeMain}>
              <div className={styles.chromeTopbar}>
                <span>Acme Studio / Posts</span>
                <kbd>⌘ K</kbd>
              </div>
              <div className={styles.chromePageHead}>
                <div>
                  <h3>Posts</h3>
                  <p>212 posts · 17 published · 4 scheduled</p>
                </div>
                <Button size="sm">New post</Button>
              </div>
              <div className={styles.chromeTabs}>All · Scheduled · Published · Failed · Drafts</div>
            </div>
          </Card>
          <Card className={styles.productCard}>
            <div className={styles.productLabel}>Workspace switcher</div>
            {[
              ['AS', 'Acme Studio', 'Owner'],
              ['NB', 'Northbank Coffee', 'Admin'],
              ['LV', 'Loom & Vine', 'Viewer'],
            ].map(([initials, name, role], index) => (
              <div
                key={name}
                className={`${styles.workspaceRow} ${index === 0 ? styles.workspaceActive : ''}`}
              >
                <span>{initials}</span>
                <b>{name}</b>
                <small>{role}</small>
              </div>
            ))}
            <div className={styles.workspaceNew}>+ New workspace</div>
          </Card>
        </div>
      </section>

      <section id="progress" className={styles.section}>
        <SectionHeader title="Checklist, publish progress, pagination, key–value" />
        <div className={styles.productGrid2}>
          <div className={styles.productStack}>
            <SetupChecklist
              title="Get set up"
              description="Three steps and you're publishing."
              steps={[
                {
                  key: 'account',
                  title: 'Connect a social account',
                  description: 'Nine networks',
                  done: true,
                },
                {
                  key: 'post',
                  title: 'Create your first post',
                  description: 'Publish now or schedule it',
                  done: false,
                  action: <Button size="sm">New post</Button>,
                },
                {
                  key: 'card',
                  title: 'Add a payment method',
                  description: 'Before your 30-day trial ends',
                  done: false,
                },
              ]}
            />
            <Card className={styles.productCard}>
              <div className={styles.productLabel}>Publish progress · inline in the composer</div>
              <PublishProgress stage="publishing" network="X" />
              <div className={styles.caption}>
                Marked live only after the platform confirms the post.
              </div>
            </Card>
          </div>
          <div className={styles.productStack}>
            <Card className={styles.productCard}>
              <div className={styles.productBetween}>
                <span className={styles.productLabel}>Pagination</span>
                <span className={`${styles.caption} ${styles.mono}`}>26–50 of 212</span>
              </div>
              <Pagination page={page} pageCount={9} onPageChange={setPage} />
            </Card>
            <Card className={styles.productCard}>
              <div className={styles.productLabel}>Key–value list · post detail</div>
              <KeyValueList
                rows={[
                  { key: 'account', label: 'Account', value: '@acme' },
                  {
                    key: 'scheduled',
                    label: 'Scheduled for',
                    value: 'Sep 12, 2026 · 09:00 GMT+2',
                    mono: true,
                  },
                  { key: 'author', label: 'Created by', value: 'Maya Khan' },
                  { key: 'api', label: 'API key', value: 'ptsl_live_9f3a…c21e', mono: true },
                ]}
              />
            </Card>
          </div>
        </div>
      </section>

      <section id="preview" className={styles.section}>
        <SectionHeader
          title="Post previews & platform settings"
          blurb="The composer preview follows each platform's proportions in neutral chrome, never the product's brand UI."
        />
        <div className={styles.previewGrid}>
          <div className={styles.previewSample}>
            <span>Preview · X</span>
            <XPreview {...preview} />
          </div>
          <div className={styles.previewSample}>
            <span>Preview · LinkedIn</span>
            <LinkedInPreview {...preview} />
          </div>
          <div className={styles.previewSample}>
            <span>Preview · Instagram</span>
            <InstagramPreview {...preview} />
          </div>
        </div>
      </section>
    </>
  );
}
