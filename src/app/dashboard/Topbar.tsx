'use client';

import { useEffect, useRef, useState } from 'react';

import Link from 'next/link';
import { usePathname, useRouter } from 'next/navigation';

import SpotlightSearch from '@/components/dashboard/SpotlightSearch';
import { Avatar, Menu } from '@/components/ds';
import { apiBrowser } from '@/lib/api/browser';
import { authClient } from '@/lib/auth-client';

import { useDashboard } from './DashboardContext';
import { initials } from './Sidebar';
import styles from './shell.module.css';

const LABELS: Record<string, string> = {
  '': 'Home',
  posts: 'Posts',
  'posts/new': 'New post',
  calendar: 'Calendar',
  accounts: 'Accounts',
  templates: 'Templates',
  analytics: 'Analytics',
  billing: 'Billing',
  integrations: 'Integrations',
  settings: 'Settings',
  'settings/team': 'Team',
  'workspaces/new': 'New workspace',
  'admin/users': 'Platform users',
  'admin/operations': 'Operations',
  'admin/platforms': 'Networks',
};

/** Breadcrumb label for the current dashboard route. */
export function routeLabel(pathname: string) {
  const rest = pathname.replace(/^\/dashboard\/?/, '');
  if (LABELS[rest] !== undefined) return LABELS[rest];
  if (rest.startsWith('posts/')) return 'Post';
  return LABELS[rest.split('/')[0]] ?? 'Dashboard';
}

const TONE_VAR = { danger: 'var(--danger)', warning: 'var(--warning)', success: 'var(--success)' };

export default function Topbar({
  navigationOpen,
  onOpenNavigation,
}: {
  navigationOpen: boolean;
  onOpenNavigation: () => void;
}) {
  const d = useDashboard();
  const pathname = usePathname();
  const router = useRouter();
  const [notifOpen, setNotifOpen] = useState(false);
  const [read, setRead] = useState<string[]>([]);
  const wrap = useRef<HTMLDivElement>(null);
  const notifications = d.notifications.filter((notification) => !read.includes(notification.id));

  // Optimistic: the bell clears at once; a failed request only means the notices return on the next load.
  const markAllRead = () => {
    setRead(d.notifications.map((notification) => notification.id));
    void apiBrowser.post('/api/v1/me/notifications/read-all').catch(() => undefined);
  };
  const markRead = (id: string) => {
    setRead((current) => [...current, id]);
    void apiBrowser.post(`/api/v1/me/notifications/${id}/read`).catch(() => undefined);
  };

  useEffect(() => {
    if (!notifOpen) return;
    const onDown = (e: PointerEvent) => {
      if (!wrap.current?.contains(e.target as Node)) setNotifOpen(false);
    };
    const onKey = (e: KeyboardEvent) => e.key === 'Escape' && setNotifOpen(false);
    document.addEventListener('pointerdown', onDown);
    document.addEventListener('keydown', onKey);
    return () => {
      document.removeEventListener('pointerdown', onDown);
      document.removeEventListener('keydown', onKey);
    };
  }, [notifOpen]);

  const signOut = async () => {
    await authClient.signOut();
    window.location.href = '/auth/sign-in';
  };

  return (
    <header className={styles.topbar}>
      <button
        type="button"
        className={`${styles.iconBtn} ${styles.navTrigger}`}
        onClick={onOpenNavigation}
        aria-label="Open navigation"
        aria-expanded={navigationOpen}
      >
        <svg
          width="16"
          height="16"
          viewBox="0 0 16 16"
          fill="none"
          stroke="currentColor"
          strokeWidth="1.6"
          aria-hidden="true"
        >
          <path d="M2 4h12M2 8h12M2 12h12" />
        </svg>
      </button>
      <div className={styles.crumbs}>
        <span>{d.workspace?.name ?? 'PayToSocial'}</span>
        <span className={styles.crumbSep}>/</span>
        <span className={styles.crumbCurrent}>{routeLabel(pathname)}</span>
      </div>

      {!d.staffConsole && <SpotlightSearch />}

      <div ref={wrap} className={styles.notifWrap}>
        <button
          type="button"
          className={`${styles.iconBtn} ${notifOpen ? styles.iconBtnOn : ''}`}
          onClick={() => setNotifOpen((o) => !o)}
          aria-label="Notifications"
          aria-expanded={notifOpen}
        >
          <svg
            width="16"
            height="16"
            viewBox="0 0 16 16"
            fill="none"
            stroke="currentColor"
            strokeWidth="1.6"
            aria-hidden="true"
          >
            <path d="M4 11V7a4 4 0 018 0v4l1 1H3l1-1zM6.5 13.5a1.5 1.5 0 003 0" />
          </svg>
          {notifications.length > 0 && <span className={styles.notifDot} />}
        </button>
        {notifOpen && (
          <div className={styles.notifPanel}>
            <div className={styles.notifHead}>
              <span>Notifications</span>
              {notifications.length > 0 && (
                <button
                  type="button"
                  className={styles.markAll}
                  onClick={markAllRead}
                >
                  Mark all read
                </button>
              )}
            </div>
            {notifications.length === 0 ? (
              <div className={styles.notifEmpty}>You&apos;re all caught up.</div>
            ) : (
              notifications.map((n) => (
                <Link
                  key={n.id}
                  href={n.href}
                  className={styles.notifRow}
                  onClick={() => {
                    markRead(n.id);
                    setNotifOpen(false);
                  }}
                >
                  <span className={styles.notifTone} style={{ background: TONE_VAR[n.tone] }} />
                  <span className={styles.notifText}>
                    {n.text}
                    {n.when && <span className={styles.notifWhen}>{n.when}</span>}
                  </span>
                </Link>
              ))
            )}
          </div>
        )}
      </div>

      <Menu
        trigger={
          <button type="button" className={styles.avatarBtn} aria-label="Account menu">
            <Avatar
              size={28}
              src={d.user.image ?? undefined}
              initials={initials(d.user.name)}
              name={d.user.name}
            />
          </button>
        }
        items={[
          { label: d.user.email, onSelect: () => router.push('/dashboard/settings') },
          { label: 'Settings', onSelect: () => router.push('/dashboard/settings') },
          'separator',
          { label: 'Sign out', destructive: true, onSelect: signOut },
        ]}
      />
    </header>
  );
}
