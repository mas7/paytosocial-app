'use client';

import Badge from '@/components/ds/Badge';
import Button from '@/components/ds/Button';
import StatusChip from '@/components/ds/StatusChip';
import { PLATFORM_NAMES, type PlatformKey } from '@/components/sections/hero-plan/platforms';

import AccountCard from './AccountCard';
import Avatar, { AvatarStack } from './Avatar';
import CalendarChip, { MoreChip } from './CalendarChip';
import EmptyState from './EmptyState';
import InlineAlert from './InlineAlert';
import InvoiceCard from './InvoiceCard';
import ListCard from './ListCard';
import PlatformIcon from './PlatformIcon';
import PostsTable from './PostsTable';
import { SkeletonCard } from './Skeleton';
import StatCard from './StatCard';
import WorkspaceTile from './WorkspaceTile';
import styles from './data.module.css';

const PHOTO = (id: string) =>
  `https://images.unsplash.com/${id}?w=200&q=80&auto=format&fit=crop&crop=faces`;

function Head({ title, lede }: { title: string; lede?: string }) {
  return (
    <div>
      <div className={styles.eyebrow}>COMPONENTS</div>
      <h2 className={styles.h2}>{title}</h2>
      {lede && <p className={styles.lede}>{lede}</p>}
    </div>
  );
}

/** Gallery for the data group: badges/chips, cards & invoice, data table, identity, feedback. */
export default function DataShowcase() {
  return (
    <div style={{ display: 'flex', flexDirection: 'column', gap: 64 }}>
      <section id="badges" className={styles.section}>
        <Head title="Badges, status chips, calendar chips" />
        <div className={styles.panel}>
          <div className={styles.demoRow}>
            <div className={styles.demoLabel}>Badge</div>
            <div className={styles.demoItems}>
              <Badge>Neutral</Badge>
              <Badge tone="brand">Owner</Badge>
              <Badge tone="success">30-day trial</Badge>
              <Badge tone="warning">Token expiring</Badge>
              <Badge tone="danger">Disconnected</Badge>
              <Badge tone="info">AI</Badge>
              <Badge mono>DEFAULT</Badge>
              <Badge
                outline
                icon={
                  <svg
                    width="11"
                    height="11"
                    viewBox="0 0 16 16"
                    fill="none"
                    stroke="currentColor"
                    strokeWidth="1.6"
                    aria-hidden="true"
                  >
                    <path d="M2 8s2.5-4 6-4 6 4 6 4-2.5 4-6 4-6-4-6-4z" />
                    <circle cx="8" cy="8" r="1.6" />
                  </svg>
                }
              >
                Read only
              </Badge>
            </div>
          </div>
          <div className={styles.demoRow}>
            <div className={styles.demoLabel}>Status chip</div>
            <div className={styles.demoItems}>
              <StatusChip status="draft" />
              <StatusChip status="scheduled">Scheduled · Sep 12, 09:00</StatusChip>
              <StatusChip status="publishing" />
              <StatusChip status="published" href="#" />
              <span style={{ display: 'inline-flex', alignItems: 'center', gap: 8 }}>
                <StatusChip
                  status="failed"
                  title="LinkedIn rejected the media: video longer than 10 minutes."
                >
                  Failed
                </StatusChip>
                <a href="#" style={{ fontSize: 12, fontWeight: 500 }}>
                  Retry
                </a>
              </span>
            </div>
          </div>
          <div className={styles.demoRow} style={{ alignItems: 'start' }}>
            <div className={styles.demoLabel} style={{ paddingTop: 4 }}>
              Calendar chip
              <div className={styles.caption} style={{ fontWeight: 400, marginTop: 4 }}>
                Colour = platform. Shape = status: solid published, outline scheduled, dashed draft,
                struck failed.
              </div>
            </div>
            <div className={styles.demoItems}>
              <CalendarChip
                platform="x"
                status="published"
                time="09:00"
                title="Launch thread on X"
                draggable
              />
              <CalendarChip
                platform="li"
                status="scheduled"
                time="14:30"
                title="Hiring post"
                draggable
              />
              <CalendarChip platform="ig" status="draft" title="Reel draft" />
              <CalendarChip platform="tt" status="failed" title="Failed TikTok" />
              <MoreChip count={6} />
            </div>
          </div>
        </div>
      </section>

      <section id="cards" className={styles.section}>
        <Head title="Cards & invoice" />
        <div className={styles.grid3}>
          <div className={styles.col}>
            <StatCard
              label="Posts this month"
              value="17"
              sub={
                <>
                  $49 flat ·{' '}
                  <span style={{ color: 'var(--success)' }}>unlimited posts</span>
                </>
              }
            />
            <StatCard
              label="Trial days left"
              badge={<Badge tone="success">Trial</Badge>}
              value={
                <>
                  12<span style={{ color: 'var(--ink-400)' }}>/30</span>
                </>
              }
              progress={0.4}
              hover
            />
            <div className={styles.caption}>Stat card · hoverable card</div>
          </div>
          <div className={styles.col}>
            <ListCard
              title="Upcoming"
              action={{ label: 'View all', href: '#' }}
              rows={[
                {
                  key: '1',
                  platform: 'x',
                  primary: 'Launch thread: three lessons from Q3',
                  meta: 'Tomorrow · 09:00 · @acme',
                },
                {
                  key: '2',
                  platform: 'li',
                  primary: "We're hiring a designer",
                  meta: 'Sep 12 · 14:30 · Acme Studio',
                },
              ]}
            />
            <div className={styles.caption}>List card with header</div>
          </div>
          <div className={styles.col}>
            <InvoiceCard
              number="INV-0912"
              period="Sep 2026"
              status="paid"
              lines={[
                { label: 'PayToSocial — monthly plan', sub: 'Sep 9 – Oct 9', amount: '$49.00' },
              ]}
              total="$49.00"
              paymentMethod="Visa ···· 4242"
              downloadHref="#"
            />
            <div className={styles.caption}>Invoice card · prints as-is on Letter/A4</div>
          </div>
        </div>
      </section>

      <section id="table" className={styles.section}>
        <Head
          title="Data table"
          lede="Live. Sort by clicking headers, search, filter by status, select rows (header checkbox is tri-state), expand a row for its timeline, open the row menu, hide columns, switch density. Header sticks while the body scrolls."
        />
        <PostsTable />
        <div className={styles.captions3}>
          <div>
            <b>Selection.</b> Row checkbox, tri-state header, bulk bar slides in above the header
            with actions and a count. Selection survives sorting and filtering.
          </div>
          <div>
            <b>Sorting &amp; columns.</b> One active sort at a time; arrow shows direction. Column
            menu toggles optional columns. Density changes row height only.
          </div>
          <div>
            <b>Rows.</b> Two-line primary cell (title + account). Expand for the status timeline and
            body. Kebab menu is contextual: Retry only appears on failed rows.
          </div>
        </div>
      </section>

      <section id="identity" className={styles.section}>
        <Head
          title="Avatars & platform icons"
          lede="Official platform marks in each brand's colour on a round tile; 16/20/24/32/40 sizes. Marks scale to 55% of the tile."
        />
        <div className={styles.grid12}>
          <div className={styles.panel} style={{ gap: 20 }}>
            <div style={{ display: 'flex', gap: 12, alignItems: 'center' }}>
              <Avatar initials="TM" size={24} />
              <Avatar initials="TM" size={32} />
              <Avatar initials="TM" size={40} />
              <Avatar src={PHOTO('photo-1494790108377-be9c29b29330')} name="Photo" size={40} />
              <Avatar initials="AS" size={40} platform="li" />
            </div>
            <AvatarStack
              avatars={[
                { initials: 'TM' },
                { src: PHOTO('photo-1507003211169-0a1dd7228f2d') },
                { src: PHOTO('photo-1438761681033-6461ffad8d80') },
              ]}
              more={4}
            />
            <WorkspaceTile initials="AS" name="Acme Studio" sub="Owner · 3 members" />
            <div className={styles.caption}>
              Sizes 24/32/40 · initials fallback · photo · platform badge · stack · workspace tile
              (square, dark)
            </div>
          </div>
          <div className={styles.panel} style={{ gap: 20 }}>
            <div className={styles.platformGrid}>
              {(Object.keys(PLATFORM_NAMES) as PlatformKey[]).map((k) => (
                <div key={k} className={styles.platformCell}>
                  <PlatformIcon platform={k} size={40} />
                  <span>{PLATFORM_NAMES[k]}</span>
                </div>
              ))}
            </div>
            <div style={{ display: 'flex', gap: 12, alignItems: 'center' }}>
              {([16, 20, 24, 32, 40] as const).map((s) => (
                <PlatformIcon key={s} platform="li" size={s} />
              ))}
              <span className={styles.caption}>16 / 20 / 24 / 32 / 40</span>
            </div>
            <div className={styles.accountGrid}>
              <AccountCard platform="x" handle="@acme" />
              <AccountCard
                platform="ig"
                handle="@acme.studio"
                health="warn"
                message="Token expires in 3 days"
              />
              <AccountCard platform="tt" handle="@acme" health="down" onReconnect={() => {}} />
            </div>
          </div>
        </div>
      </section>

      <section id="feedback" className={styles.section}>
        <Head title="Empty state, skeleton, inline alert" />
        <div className={styles.grid2}>
          <EmptyState
            icon={
              <svg
                width="22"
                height="22"
                viewBox="0 0 16 16"
                fill="none"
                stroke="currentColor"
                strokeWidth="1.4"
                aria-hidden="true"
              >
                <rect x="2" y="3" width="12" height="11" rx="1.5" />
                <path d="M2 7h12M5 1.5v3M11 1.5v3" />
              </svg>
            }
            title="Nothing scheduled yet"
            description="Connect an account, then schedule something for this week. Posts are unlimited."
            actions={
              <>
                <Button>Connect account</Button>
                <Button variant="secondary">Browse templates</Button>
              </>
            }
          />
          <div className={styles.col}>
            <SkeletonCard />
            <InlineAlert tone="danger" action={{ label: 'Reconnect' }}>
              <b>TikTok @acme is disconnected.</b> 2 scheduled posts will fail unless you reconnect.
            </InlineAlert>
            <InlineAlert tone="warning">
              <b>Instagram token expires in 3 days.</b> We&apos;ll try to refresh it automatically.
            </InlineAlert>
            <InlineAlert tone="info">
              This workspace is billed to <b>Tom Merritt</b>. Only the owner can change payment
              methods.
            </InlineAlert>
            <InlineAlert tone="success">
              Subscribed. Your next invoice is{' '}
              <b style={{ fontFamily: 'var(--font-mono)' }}>$49.00</b> on Oct 9.
            </InlineAlert>
          </div>
        </div>
      </section>
    </div>
  );
}
