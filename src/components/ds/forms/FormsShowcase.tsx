'use client';

import { useState } from 'react';

import { PLATFORM_COLORS, platformLogo, type PlatformKey } from '@/components/sections/hero-plan/platforms';

import Checkbox from './Checkbox';
import CodeBlock from './CodeBlock';
import CopyField from './CopyField';
import Dropdown, { type DropdownItem } from './Dropdown';
import Input from './Input';
import RadioCards from './RadioCards';
import Slider from './Slider';
import Textarea from './Textarea';
import Toggle from './Toggle';
import styles from './forms.module.css';

const ROLES: DropdownItem[] = [
  { value: 'owner', label: 'Owner', sub: 'Billing, members, everything' },
  { value: 'admin', label: 'Admin', sub: 'Manage accounts and posts' },
  { value: 'editor', label: 'Editor', sub: 'Create and schedule posts' },
  { value: 'viewer', label: 'Viewer', sub: 'Read only' },
];

const ROLE_HELP: Record<string, string> = {
  owner: 'Owners can change billing and delete the workspace.',
  admin: 'Admins connect accounts and manage members.',
  editor: 'Editors create and schedule posts on every connected account.',
  viewer: 'Viewers see the calendar and billing history.',
};

const acct = (key: PlatformKey, label: string, sub: string, extra: Partial<DropdownItem> = {}) => ({
  value: `${key}:${sub}`,
  label,
  sub,
  icon: platformLogo(key, undefined, 12),
  iconBg: PLATFORM_COLORS[key],
  ...extra,
});

const ACCOUNTS: DropdownItem[] = [
  { group: 'X', options: [acct('x', 'Acme Studio', '@acmestudio', { tag: { label: 'Healthy', tone: 'success' } }), acct('x', 'Tom Ford', '@tomf')] },
  {
    group: 'LinkedIn',
    options: [
      acct('li', 'Acme Studio', 'Company page', { tag: { label: 'Expires in 3d', tone: 'warning' } }),
      acct('li', 'Tom Ford', 'Personal profile'),
    ],
  },
  {
    group: 'Instagram',
    options: [acct('ig', 'acme.studio', '@acme.studio', { disabled: true, tag: { label: 'Reconnect', tone: 'danger' } })],
  },
  { group: 'TikTok', options: [acct('tt', 'Acme Studio', '@acmestudio')] },
];

const EVENTS: DropdownItem[] = [
  { value: 'post.published', label: 'post.published' },
  { value: 'post.failed', label: 'post.failed' },
  { value: 'post.scheduled', label: 'post.scheduled' },
  { value: 'invoice.paid', label: 'invoice.paid' },
  { value: 'payment.failed', label: 'payment.failed' },
  { value: 'account.disconnected', label: 'account.disconnected' },
];

const CODE = [
  {
    label: 'cURL',
    code: `curl https://api.paytosocial.com/v1/posts \\
  -H "Authorization: Bearer $PTS_KEY" \\
  -d platform=x \\
  -d "content=Ship day." \\
  -d schedule_at=2026-09-12T09:00:00Z`,
  },
  {
    label: 'Node',
    code: `const res = await fetch('https://api.paytosocial.com/v1/posts', {
  method: 'POST',
  headers: { Authorization: \`Bearer \${process.env.PTS_KEY}\` },
  body: JSON.stringify({ platform: 'x', content: 'Ship day.',
    schedule_at: '2026-09-12T09:00:00Z' }),
});`,
  },
  {
    label: 'Python',
    code: `import requests, os
requests.post("https://api.paytosocial.com/v1/posts",
  headers={"Authorization": f"Bearer {os.environ['PTS_KEY']}"},
  json={"platform": "x", "content": "Ship day.",
        "schedule_at": "2026-09-12T09:00:00Z"})`,
  },
];

const OURS = 49; // One plan · everything unlimited
const BUFFER_PER_CHANNEL = 6; // Essentials · per channel
const HOOTSUITE = 99; // Professional · flat
const usd = (n: number) => `$${n.toFixed(2)}`;

export default function FormsShowcase() {
  const [text, setText] = useState('Ship day. New pricing is live: $49 a month, everything unlimited.');
  const [role, setRole] = useState<string | null>(null);
  const [role2, setRole2] = useState<string | null>('editor');
  const [account, setAccount] = useState<string | null>(null);
  const [events, setEvents] = useState<string[]>(['post.published', 'post.failed']);
  const [comments, setComments] = useState(true);
  const [duet, setDuet] = useState(true);
  const [timing, setTiming] = useState('schedule');
  const [channels, setChannels] = useState(12);
  const buffer = channels * BUFFER_PER_CHANNEL;

  return (
    <>
      <section id="forms" className={styles.section}>
        <div>
          <div className={styles.eyebrow}>COMPONENTS</div>
          <h2 className={styles.h2}>Form controls</h2>
        </div>
        <div className={styles.grid2}>
          <div className={`${styles.panelCard} ${styles.panelCardWide}`}>
            <div className={styles.cardTitle}>Input</div>
            <Input label="Workspace name" defaultValue="Acme Studio" helper="Shown to your team and clients." />
            <Input label="Slug" defaultValue="acme" prefix="paytosocial.com/" mono helper="Focused, with prefix." />
            <Input label="Email" defaultValue="tom@acme" type="email" error="Enter a valid email address." />
            <Input label="Owner" defaultValue="tom@acme.co" disabled />
          </div>
          <div className={`${styles.panelCard} ${styles.panelCardWide}`}>
            <div className={styles.cardTitle}>Textarea with counter · Select</div>
            <Textarea
              label="Post content"
              rows={4}
              value={text}
              onChange={(e) => setText(e.target.value)}
              helper="Type to update the counters."
              limits={[
                { label: 'X', max: 280 },
                { label: 'LinkedIn', max: 3000 },
              ]}
            />
            <Dropdown
              label="Role"
              items={ROLES}
              value={role2}
              onChange={setRole2}
              helper={
                <>
                  Custom dropdown — see <a href="#dropdown">Dropdown / combobox</a>.
                </>
              }
            />
            <div className={styles.field}>
              <span className={styles.label}>Checkbox</span>
              <div className={styles.row}>
                <Checkbox checked={comments} onChange={(e) => setComments(e.target.checked)}>
                  Allow comments
                </Checkbox>
                <Checkbox indeterminate readOnly checked={false}>
                  Indeterminate
                </Checkbox>
                <Checkbox disabled>Disabled</Checkbox>
              </div>
            </div>
            <div className={styles.field}>
              <span className={styles.label}>Toggle</span>
              <div className={styles.row}>
                <Toggle checked={duet} onChange={setDuet}>
                  Allow duet
                </Toggle>
                <Toggle checked={false} disabled>
                  Disabled
                </Toggle>
              </div>
            </div>
          </div>
        </div>
      </section>

      <section id="dropdown" className={styles.section}>
        <div>
          <div className={styles.eyebrow}>COMPONENTS</div>
          <h2 className={styles.h2}>Dropdown / combobox</h2>
          <p className={styles.lede}>
            One custom component, no native select anywhere. Type to search, ↑↓ to move, ↵ to pick, Esc to close, click outside
            to dismiss. Variants: plain, searchable, grouped with icons and health tags, multi-select with footer.
          </p>
        </div>
        <div className={styles.grid3}>
          <div className={`${styles.panelCard} ${styles.panelCardTall}`}>
            <div className={styles.cardTitle}>Plain · role</div>
            <Dropdown
              label="Role"
              items={ROLES}
              value={role}
              onChange={setRole}
              placeholder="Pick a role"
              helper={role ? ROLE_HELP[role] : 'Nothing selected yet — the trigger shows the placeholder.'}
            />
            <div className={styles.cardTitle} style={{ marginTop: 8 }}>
              Disabled
            </div>
            <Dropdown items={ROLES} value="owner" disabled />
            <div className={styles.cardTitle} style={{ marginTop: 8 }}>
              Error
            </div>
            <Dropdown items={ACCOUNTS} value={null} placeholder="Select an account" error="Pick the account this post goes to." />
          </div>
          <div className={`${styles.panelCard} ${styles.panelCardTall}`}>
            <div className={styles.cardTitle}>Searchable, grouped · account picker</div>
            <Dropdown
              label="Post to"
              items={ACCOUNTS}
              value={account}
              onChange={setAccount}
              searchable
              placeholder="Choose an account"
              searchPlaceholder="Search accounts…"
              helper="Grouped by platform. Disconnected accounts are listed but not selectable, with a Reconnect tag."
            />
          </div>
          <div className={`${styles.panelCard} ${styles.panelCardTall}`}>
            <div className={styles.cardTitle}>Multi-select · webhook events</div>
            <Dropdown
              label="Events"
              items={EVENTS}
              multi
              values={events}
              onChange={setEvents}
              searchable
              placeholder="Choose events"
              searchPlaceholder="Filter events…"
              helper="Selected values render as removable chips under the trigger; the trigger summarises the count."
            />
          </div>
        </div>
      </section>

      <section id="inputs2" className={styles.section}>
        <div>
          <div className={styles.eyebrow}>COMPONENTS</div>
          <h2 className={styles.h2}>Radio, slider, copy field, code block</h2>
        </div>
        <div className={styles.grid3}>
          <div className={styles.panelCard}>
            <div className={styles.cardTitle}>Radio · publish timing</div>
            <RadioCards
              value={timing}
              onChange={setTiming}
              options={[
                { value: 'now', label: 'Publish now', sub: 'Goes live as soon as you confirm.' },
                { value: 'schedule', label: 'Schedule', sub: 'Pick a time; we publish it for you.' },
                { value: 'draft', label: 'Save as draft', sub: 'Only your team can see it.' },
              ]}
            />
            <div className={styles.caption}>Radio cards for 2–3 weighty choices; plain radios for short lists.</div>
          </div>
          <div className={styles.panelCard}>
            <div className={styles.cardTitle}>Slider · savings calculator</div>
            <Slider min={1} max={40} value={channels} onChange={setChannels} label="Social channels" />
            <div className={styles.priceGrid}>
              <div className={styles.price}>
                <span>PayToSocial</span>
                <span className={`${styles.priceNum} ${styles.priceOurs}`}>{usd(OURS)}</span>
                <span className={styles.priceSub}>Flat · everything unlimited</span>
              </div>
              <div className={styles.price}>
                <span>Buffer</span>
                <span className={styles.priceNum}>{usd(buffer)}</span>
                <span className={styles.priceSub}>
                  {channels} × {usd(BUFFER_PER_CHANNEL)}
                </span>
              </div>
              <div className={styles.price}>
                <span>Hootsuite</span>
                <span className={styles.priceNum}>{usd(HOOTSUITE)}</span>
                <span className={styles.priceSub}>Professional · flat</span>
              </div>
            </div>
            <div className={[styles.note, OURS > buffer ? styles.noteWarn : ''].join(' ')}>
              {OURS <= buffer
                ? `You save ${usd(buffer - OURS)} a month vs Buffer — and ${usd(HOOTSUITE - OURS)} vs Hootsuite.`
                : `Under 9 channels Buffer costs less — but PayToSocial adds unlimited workspaces and team members.`}
            </div>
          </div>
          <div className={styles.panelCard}>
            <div className={styles.cardTitle}>Copy field · code block</div>
            <CopyField label="Webhook signing secret" value="whsec_4f1c8a2b7d9e0f3a6c5b4d2e1f0a9b2e" display="whsec_4f1c…9b2e" />
            <CodeBlock tabs={CODE} />
          </div>
        </div>
      </section>
    </>
  );
}
