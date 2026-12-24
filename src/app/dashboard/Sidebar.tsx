'use client';

import { useEffect, useRef, useState } from 'react';

import Link from 'next/link';
import { usePathname, useRouter } from 'next/navigation';

import { Brand, Button, ProgressRing } from '@/components/ds';
import { useWorkspace } from '@/contexts/WorkspaceContext';
import type { Workspace } from '@/lib/api/contracts';
import { ROLE_LABEL } from '@/lib/permissions';
import { TRIAL_DAYS } from '@/lib/trial';

import { useDashboard } from './DashboardContext';
import styles from './shell.module.css';

const ICONS = {
  home: 'M2 2h5v5H2zM9 2h5v5H9zM2 9h5v5H2zM9 9h5v5H9z',
  posts: 'M3 12l7-7 2 2-7 7H3v-2z',
  calendar: 'M2 3h12v11H2zM2 7h12M5 1.5v3M11 1.5v3',
  accounts: 'M8 2a6 6 0 100 12A6 6 0 008 2zM5.5 8a2.5 2.5 0 015 0',
  templates: 'M3 3h10v10H3zM6 6h4M6 9h3',
  analytics: 'M2 13l4-5 3 3 5-7',
  billing: 'M2 4h12v9H2zM2 7h12',
  integrations: 'M6 10l-3 3M10 6l3-3M4 8l4 4 4-4-4-4z',
  team: 'M6 5a2.5 2.5 0 100 .01M11.5 6a2 2 0 100 .01M1.5 13c.5-2.5 2.3-4 4.5-4s4 1.5 4.5 4M10 9.5c1.8 0 3.2 1.2 3.7 3.5',
  settings: 'M8 5.5a2.5 2.5 0 100 5 2.5 2.5 0 000-5zM8 1.5v2M8 12.5v2M1.5 8h2M12.5 8h2',
  operations: 'M2 13V9M6 13V5M10 13V7M14 13V3',
  networks: 'M4 8h8M8 2a6 6 0 100 12A6 6 0 008 2zM8 2c1.7 1.6 2.5 3.6 2.5 6S9.7 12.4 8 14M8 2C6.3 3.6 5.5 5.6 5.5 8s.8 4.4 2.5 6',
  users: 'M5.5 7a2.5 2.5 0 100-5 2.5 2.5 0 000 5zM1 14c.4-3 2-4.5 4.5-4.5S9.6 11 10 14M11 3.5a2 2 0 010 4M11.5 9.5c2 0 3.2 1.4 3.5 4.5',
};

export function initials(name: string) {
  return name
    .split(/\s+/)
    .map((w) => w[0])
    .join('')
    .slice(0, 2)
    .toUpperCase();
}

export function workspaceColor(workspace: Workspace) {
  const color = workspace.settings.color;
  return typeof color === 'string' && /^#[\da-f]{6}$/i.test(color) ? color : 'var(--ink-900)';
}

function Icon({ d }: { d: string }) {
  return (
    <svg
      width="15"
      height="15"
      viewBox="0 0 16 16"
      fill="none"
      stroke="currentColor"
      strokeWidth="1.6"
      aria-hidden="true"
    >
      <path d={d} />
    </svg>
  );
}

export default function Sidebar({
  mobile = false,
  onNavigate,
}: {
  mobile?: boolean;
  onNavigate?: () => void;
}) {
  const d = useDashboard();
  const pathname = usePathname();
  const down = d.accounts.some((a) => a.health === 'down');

  type Item =
    | { href: string; label: string; icon: string; exact?: boolean; count?: number; dot?: boolean }
    | 'divider';
  const staffItems: Item[] = [
    ...(d.canSeeUsers ? [{ href: '/dashboard/admin/users', label: 'Platform users', icon: ICONS.users }] : []),
    ...(d.canSeeOperations ? [{ href: '/dashboard/admin/operations', label: 'Operations', icon: ICONS.operations }] : []),
    ...(d.canManagePlatforms ? [{ href: '/dashboard/admin/platforms', label: 'Networks', icon: ICONS.networks }] : []),
  ];
  const items: Item[] = d.staffConsole ? staffItems : [
    { href: '/dashboard', label: 'Home', icon: ICONS.home, exact: true },
    { href: '/dashboard/posts', label: 'Posts', icon: ICONS.posts, count: d.postsCount },
    { href: '/dashboard/calendar', label: 'Calendar', icon: ICONS.calendar },
    { href: '/dashboard/accounts', label: 'Accounts', icon: ICONS.accounts, dot: down },
    { href: '/dashboard/analytics', label: 'Analytics', icon: ICONS.analytics },
    'divider',
    ...(d.canSeeBilling
      ? [
          { href: '/dashboard/billing', label: 'Billing', icon: ICONS.billing },
        ]
      : []),
    { href: '/dashboard/settings', label: 'Settings', icon: ICONS.settings, exact: true },
    ...(staffItems.length ? ['divider' as const, ...staffItems] : []),
  ];

  return (
    <nav
      className={`${styles.sidebar} ${mobile ? styles.sidebarMobile : ''}`}
      aria-label={mobile ? 'Dashboard navigation' : 'Dashboard'}
      onClick={(event) => {
        if ((event.target as Element).closest('a')) onNavigate?.();
      }}
    >
      <div className={styles.brandRow}>
        <Brand href="/dashboard" />
      </div>

      {!d.staffConsole && <WorkspaceMenu onNavigate={onNavigate} />}

      {d.staffConsole ? (
        <div className={styles.readOnly}>Staff</div>
      ) : d.canPost ? (
        <Button href="/dashboard/posts/new" className={styles.newPost}>
          <svg
            width="14"
            height="14"
            viewBox="0 0 16 16"
            fill="none"
            stroke="currentColor"
            strokeWidth="1.8"
            aria-hidden="true"
          >
            <path d="M8 3v10M3 8h10" />
          </svg>
          New post
          <kbd className={styles.newPostKey}>N</kbd>
        </Button>
      ) : (
        <div className={styles.readOnly}>Read-only access</div>
      )}

      <div className={styles.nav}>
        {items.map((it, i) =>
          it === 'divider' ? (
            <div key={`d${i}`} className={styles.navDivider} />
          ) : (
            <Link
              key={it.href}
              href={it.href}
              prefetch
              className={`${styles.navItem} ${(it.exact ? pathname === it.href : pathname === it.href || pathname.startsWith(it.href + '/')) ? styles.navActive : ''}`}
            >
              <Icon d={it.icon} />
              {it.label}
              {it.count !== undefined && it.count > 0 && (
                <span className={styles.navCount}>{it.count}</span>
              )}
              {it.dot && <span className={styles.navDot} aria-label="Needs attention" />}
            </Link>
          )
        )}
      </div>

      {d.isOwner && !d.subscribed && (
        <div className={styles.sideFoot}>
          <ProgressRing value={d.trial.daysLeft} max={TRIAL_DAYS} label="Trial days left" />
          <div>
            <div className={`ds-mono-num ${styles.freeValue}`}>
              {d.trial.daysLeft}
              <span className={styles.freeOf}>/{TRIAL_DAYS}</span>
            </div>
            <div className={styles.freeLabel}>{d.trial.active ? 'trial days left' : 'trial ended'}</div>
          </div>
        </div>
      )}
    </nav>
  );
}

/** Workspace tile with a popover listing the user's workspaces and "New workspace". */
function WorkspaceMenu({ onNavigate }: { onNavigate?: () => void }) {
  const d = useDashboard();
  const router = useRouter();
  const { activeWorkspace, userWorkspaces, setActiveWorkspace, setIsSwitching, isSwitching } =
    useWorkspace();
  const [open, setOpen] = useState(false);
  const wrap = useRef<HTMLDivElement>(null);

  useEffect(() => {
    if (!open) return;
    const onDown = (e: PointerEvent) => {
      if (!wrap.current?.contains(e.target as Node)) setOpen(false);
    };
    const onKey = (e: KeyboardEvent) => e.key === 'Escape' && setOpen(false);
    document.addEventListener('pointerdown', onDown);
    document.addEventListener('keydown', onKey);
    return () => {
      document.removeEventListener('pointerdown', onDown);
      document.removeEventListener('keydown', onKey);
    };
  }, [open]);

  const ws = activeWorkspace ?? d.workspace;
  const list = userWorkspaces.length ? userWorkspaces : d.workspaces;
  if (!ws) return null;

  const pick = (w: Workspace) => {
    setOpen(false);
    onNavigate?.();
    if (w.id === ws.id) return;
    setIsSwitching(true);
    setActiveWorkspace(w);
    setTimeout(() => router.refresh(), 100); // cookie first, then re-render the server tree
  };

  return (
    <div ref={wrap} className={styles.wsWrap}>
      <button
        type="button"
        className={`${styles.wsTile} ${open ? styles.wsOpen : ''}`}
        onClick={() => !isSwitching && setOpen((o) => !o)}
        aria-haspopup="listbox"
        aria-expanded={open}
      >
        <span
          data-testid="workspace-mark"
          className={styles.wsMark}
          style={{ background: workspaceColor(ws) }}
        >
          {initials(ws.name)}
        </span>
        <span className={styles.wsText}>
          <span className={styles.wsName}>{ws.name}</span>
          <span className={styles.wsRole}>
            {ROLE_LABEL[d.role]}
            {d.isViewer ? ' · read-only' : ''}
          </span>
        </span>
        <svg
          width="14"
          height="14"
          viewBox="0 0 16 16"
          fill="none"
          stroke="currentColor"
          strokeWidth="1.8"
          aria-hidden="true"
        >
          <path d="M5 6l3-3 3 3M5 10l3 3 3-3" />
        </svg>
      </button>
      {open && (
        <div className={styles.wsPanel} role="listbox">
          {list.map((w) => (
            <button
              key={w.id}
              type="button"
              role="option"
              aria-selected={w.id === ws.id}
              className={`${styles.wsItem} ${w.id === ws.id ? styles.wsItemActive : ''}`}
              onClick={() => pick(w)}
            >
              <span className={styles.wsItemMark} style={{ background: workspaceColor(w) }}>
                {initials(w.name)}
              </span>
              <span className={styles.wsItemName}>{w.name}</span>
              <span className={styles.wsItemRole}>
                {w.role ? ROLE_LABEL[w.role] : 'Member'}
              </span>
            </button>
          ))}
          <div className={styles.navDivider} />
          <button
            type="button"
            className={styles.wsNew}
            onClick={() => {
              setOpen(false);
              onNavigate?.();
              router.push('/dashboard/workspaces/new');
            }}
          >
            <span className={styles.wsNewMark}>+</span>
            New workspace
          </button>
        </div>
      )}
    </div>
  );
}
