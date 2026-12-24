'use client';

import { useRef, useState } from 'react';

import Button from '../Button';
import StatusChip from '../StatusChip';
import Drawer from './Drawer';
import Menu, { MenuList, type MenuItem } from './Menu';
import Modal from './Modal';
import Segmented from './Segmented';
import Tabs from './Tabs';
import { ToastCard, ToastProvider, useToast } from './Toast';
import Tooltip from './Tooltip';
import styles from './overlays.module.css';

const API_KEY = 'ptsl_live_example_key_for_the_design_page';

const Warn = (
  <svg width="14" height="14" viewBox="0 0 16 16" fill="none" stroke="currentColor" strokeWidth="1.6" aria-hidden="true">
    <path d="M8 2l6.5 11.5H1.5L8 2z" />
    <path d="M8 7v3M8 12h.01" />
  </svg>
);

/** Body of the API-key modal (shared by the live modal and the static preview). */
function ApiKeyBody() {
  return (
    <>
      <div className={styles.codeRow}>
        <code className={styles.code}>{API_KEY}</code>
        <Button variant="secondary" style={{ height: 38, fontSize: 13, padding: '0 12px' }} onClick={() => navigator.clipboard?.writeText(API_KEY)}>
          Copy
        </Button>
      </div>
      <div className={styles.warn}>
        {Warn}
        Store it in a secrets manager. Anyone with this key can publish to your connected accounts.
      </div>
    </>
  );
}

const MENU_ITEMS: MenuItem[] = [
  {
    label: 'Edit post',
    icon: (
      <svg width="14" height="14" viewBox="0 0 16 16" fill="none" stroke="currentColor" strokeWidth="1.6" aria-hidden="true">
        <path d="M3 12l7-7 2 2-7 7H3v-2z" />
      </svg>
    ),
    onSelect: () => {},
  },
  {
    label: 'Duplicate',
    icon: (
      <svg width="14" height="14" viewBox="0 0 16 16" fill="none" stroke="currentColor" strokeWidth="1.6" aria-hidden="true">
        <rect x="5" y="5" width="9" height="9" rx="1.5" />
        <path d="M11 5V3.5A1.5 1.5 0 009.5 2h-6A1.5 1.5 0 002 3.5v6A1.5 1.5 0 003.5 11H5" />
      </svg>
    ),
    onSelect: () => {},
  },
  {
    label: 'Reschedule',
    shortcut: 'R',
    icon: (
      <svg width="14" height="14" viewBox="0 0 16 16" fill="none" stroke="currentColor" strokeWidth="1.6" aria-hidden="true">
        <rect x="2" y="3" width="12" height="11" rx="1.5" />
        <path d="M2 7h12M5 1.5v3M11 1.5v3" />
      </svg>
    ),
    onSelect: () => {},
  },
  'separator',
  {
    label: 'Delete',
    destructive: true,
    icon: (
      <svg width="14" height="14" viewBox="0 0 16 16" fill="none" stroke="currentColor" strokeWidth="1.6" aria-hidden="true">
        <path d="M3 4h10M6 4V2.5h4V4M4 4l.8 9h6.4L12 4" />
      </svg>
    ),
    onSelect: () => {},
  },
];

const TABS = [
  { value: 'posts', label: 'Posts', count: 12 },
  { value: 'accounts', label: 'Accounts', count: 4 },
  { value: 'billing', label: 'Billing' },
];
const TAB_BODY: Record<string, string> = {
  posts: 'Scheduled and published posts across every connected account.',
  accounts: 'Connected social accounts and their token health.',
  billing: 'Your $49 monthly plan, invoices and the card on file.',
};
const PERIODS = [
  { value: '7d', label: '7D' },
  { value: '30d', label: '30D' },
  { value: '90d', label: '90D' },
  { value: 'all', label: 'All' },
];

function Overlays() {
  const [modal, setModal] = useState(false);
  const [drawer, setDrawer] = useState(false);
  const toast = useToast();
  const n = useRef(0);
  const fire = () => {
    const kinds = [
      () =>
        toast({
          tone: 'success',
          title: 'Post published',
          description: (
            <>
              Published to X at <span className="ds-mono-num">09:00</span>. <a href="#">View on X</a>
            </>
          ),
        }),
      () =>
        toast({
          tone: 'error',
          title: 'Publish failed',
          description: (
            <>
              TikTok rejected the video. <a href="#">Retry</a>
            </>
          ),
        }),
      () => toast({ tone: 'action', title: 'Post moved to Sep 14', action: { label: 'Undo', onClick: () => {} } }),
    ];
    kinds[n.current++ % kinds.length]();
  };

  return (
    <section className={styles.section} id="overlays">
      <div>
        <div className={styles.eyebrow}>COMPONENTS</div>
        <h2 className={styles.heading}>Modal, drawer, toast</h2>
        <p className={styles.lede}>Live: open them.</p>
      </div>
      <div className={styles.row}>
        <Button variant="secondary" onClick={() => setModal(true)}>
          Open modal
        </Button>
        <Button variant="secondary" onClick={() => setDrawer(true)}>
          Open drawer
        </Button>
        <Button variant="secondary" onClick={fire}>
          Fire toast
        </Button>
      </div>

      <Modal
        open={modal}
        onClose={() => setModal(false)}
        title="Your API key"
        description="Copy it now. You won't see it again."
        footer={<Button onClick={() => setModal(false)}>I&apos;ve saved it</Button>}
      >
        <ApiKeyBody />
      </Modal>

      <Drawer
        open={drawer}
        onClose={() => setDrawer(false)}
        title="Post details"
        description="Scheduled · Sep 12, 09:00"
        footer={
          <>
            <Button variant="secondary" onClick={() => setDrawer(false)}>
              Close
            </Button>
            <Button>Edit post</Button>
          </>
        }
      >
        <p style={{ margin: 0, fontSize: 14, color: 'var(--ink-700)', lineHeight: 1.55 }}>
          Drawer body. 420px wide, slides in from the right; same scrim, Esc and click-outside as the modal.
        </p>
      </Drawer>

      <div className={styles.grid2}>
        <div className={styles.stage}>
          <div className={`${styles.modal} ${styles.dialog}`} style={{ border: '1px solid var(--line-200)' }}>
            <div className={styles.body}>
              <div className={styles.head}>
                <div>
                  <div className={styles.title}>Your API key</div>
                  <p className={styles.description}>Copy it now. You won&apos;t see it again.</p>
                </div>
                <button type="button" className={styles.close} aria-label="Close">
                  <svg width="14" height="14" viewBox="0 0 16 16" fill="none" stroke="currentColor" strokeWidth="1.8" aria-hidden="true">
                    <path d="M4 4l8 8M12 4l-8 8" />
                  </svg>
                </button>
              </div>
              <ApiKeyBody />
              <div className={styles.footer}>
                <Button>I&apos;ve saved it</Button>
              </div>
            </div>
          </div>
        </div>
        <div className={styles.stack}>
          <ToastCard
            tone="success"
            title="Post published"
            description={
              <>
                Published to X at <span className="ds-mono-num">09:00</span>. <a href="#">View on X</a>
              </>
            }
            onClose={() => {}}
          />
          <ToastCard
            tone="error"
            title="Publish failed"
            description={
              <>
                TikTok rejected the video. <a href="#">Retry</a>
              </>
            }
            onClose={() => {}}
          />
          <ToastCard tone="action" title="Post moved to Sep 14" action={{ label: 'Undo', onClick: () => {} }} />
          <div className={styles.caption}>Toasts: success, error, action (dark). Top-right, 5s, stack of 3.</div>
        </div>
      </div>
    </section>
  );
}

function Navigation() {
  const [tab, setTab] = useState('posts');
  const [period, setPeriod] = useState('30d');
  const [view, setView] = useState('month');

  return (
    <section className={styles.section} id="nav">
      <div>
        <div className={styles.eyebrow}>COMPONENTS</div>
        <h2 className={styles.heading}>Tabs, dropdown menu, tooltip</h2>
      </div>
      <div className={styles.grid3}>
        <div className={styles.panel}>
          <Tabs items={TABS} value={tab} onChange={setTab} aria-label="Sections" />
          <div className={styles.tabBody}>{TAB_BODY[tab]}</div>
          <div className={styles.row}>
            <Segmented items={PERIODS} value={period} onChange={setPeriod} mono aria-label="Period" />
            <Segmented
              items={[
                { value: 'month', label: 'Month' },
                { value: 'week', label: 'Week' },
              ]}
              value={view}
              onChange={setView}
              aria-label="Calendar view"
            />
          </div>
          <div className={styles.caption}>Underline tabs for page sections · segmented for time period, month/week.</div>
        </div>
        <div className={styles.stack}>
          <MenuList items={MENU_ITEMS} />
          <Menu
            align="left"
            trigger={
              <Button variant="secondary" size="sm">
                Live menu
              </Button>
            }
            items={MENU_ITEMS}
          />
          <div className={styles.caption}>Dropdown menu · shortcut hint · destructive last</div>
        </div>
        <div className={styles.stack}>
          <div className={styles.tip} style={{ position: 'relative', bottom: 'auto', animation: 'none' }}>
            LinkedIn rejected the media: video longer than 10 minutes.
            <span className={styles.tipArrow} aria-hidden="true" />
          </div>
          <Tooltip content="LinkedIn rejected the media: video longer than 10 minutes.">
            <StatusChip status="failed" />
          </Tooltip>
          <div className={styles.caption}>Tooltip · dark, 12px, 240 max, 300ms delay (hover the chip)</div>
        </div>
      </div>
    </section>
  );
}

/** Gallery: "Modal, drawer, toast" + "Tabs, dropdown menu, tooltip" sections with live state. */
export default function OverlaysShowcase() {
  return (
    <ToastProvider>
      <div style={{ display: 'flex', flexDirection: 'column', gap: 64 }}>
        <Overlays />
        <Navigation />
      </div>
    </ToastProvider>
  );
}
