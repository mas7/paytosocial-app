'use client';

import { useCallback, useEffect, useMemo, useRef, useState } from 'react';

import { useRouter } from 'next/navigation';

import { SEARCH_EVENT, useDashboard } from '@/app/dashboard/DashboardContext';
import { PlatformIcon } from '@/components/ds';
import { PLATFORM_NAMES } from '@/components/sections/hero-plan/platforms';
import { authClient } from '@/lib/auth-client';

import styles from './SpotlightSearch.module.css';

interface Result {
  id: string;
  group: 'Posts' | 'Accounts' | 'Actions' | 'Go to';
  text: string;
  meta?: string;
  icon: React.ReactNode;
  run: () => void;
}

const STATUS_LABEL: Record<string, string> = {
  draft: 'Draft',
  scheduled: 'Scheduled',
  publishing: 'Publishing',
  published: 'Published',
  failed: 'Failed',
};

const Glyph = ({ children }: { children: React.ReactNode }) => (
  <span className={styles.glyph}>{children}</span>
);

/** ⌘K palette: jump to a screen, run an action, or open a connected account. */
export default function SpotlightSearch() {
  const d = useDashboard();
  const router = useRouter();
  const [open, setOpen] = useState(false);
  const [q, setQ] = useState('');
  const [active, setActive] = useState(0);
  const input = useRef<HTMLInputElement>(null);

  const results = useMemo<Result[]>(() => {
    const go = (href: string) => () => router.push(href);
    const screens: [string, string][] = [
      ['Home', '/dashboard'],
      ['Posts', '/dashboard/posts'],
      ['Calendar', '/dashboard/calendar'],
      ['Accounts', '/dashboard/accounts'],
      ['Analytics', '/dashboard/analytics'],
      ...(d.canSeeBilling
        ? ([
            ['Billing', '/dashboard/billing'],
          ] as [string, string][])
        : []),
      ['Settings', '/dashboard/settings'],
    ];
    const all: Result[] = [
      ...d.posts.map<Result>((p) => ({
        id: `p-${p.id}`,
        group: 'Posts',
        text: p.title,
        meta: `${STATUS_LABEL[p.status] ?? p.status} · ${p.when}`,
        icon: <PlatformIcon platform={p.platform} size={24} />,
        run: go(`/dashboard/posts/${p.id}`),
      })),
      ...d.accounts.map<Result>((a) => ({
        id: `a-${a.id}`,
        group: 'Accounts',
        text: `${a.handle} · ${PLATFORM_NAMES[a.platform]}`,
        meta:
          a.health === 'down' ? 'Disconnected' : a.health === 'warn' ? 'Token expiring' : 'Healthy',
        icon: <PlatformIcon platform={a.platform} size={24} dim={a.health === 'down'} />,
        run: go('/dashboard/accounts'),
      })),
      ...(d.canPost
        ? [
            {
              id: 'new',
              group: 'Actions' as const,
              text: 'New post',
              meta: 'N',
              icon: <Glyph>+</Glyph>,
              run: go('/dashboard/posts/new'),
            },
            {
              id: 'connect',
              group: 'Actions' as const,
              text: 'Connect a social account',
              icon: <Glyph>+</Glyph>,
              run: go('/dashboard/accounts'),
            },
          ]
        : []),
      ...(d.isOwner
        ? [
            {
              id: 'card',
              group: 'Actions' as const,
              text: 'Add a payment method',
              icon: <Glyph>$</Glyph>,
              run: go('/dashboard/billing'),
            },
          ]
        : []),
      {
        id: 'ai',
        group: 'Actions',
        text: 'Ask the assistant',
        meta: 'A',
        icon: <Glyph>✦</Glyph>,
        run: () => d.openAssistant(),
      },
      {
        id: 'out',
        group: 'Actions',
        text: 'Sign out',
        icon: <Glyph>→</Glyph>,
        run: async () => {
          await authClient.signOut();
          window.location.assign('/auth/sign-in');
        },
      },
      ...screens.map<Result>(([label, href]) => ({
        id: `s-${href}`,
        group: 'Go to',
        text: label,
        icon: <Glyph>→</Glyph>,
        run: go(href),
      })),
    ];
    const needle = q.trim().toLowerCase();
    const hits = needle
      ? all.filter((r) => (r.text + ' ' + (r.meta ?? '')).toLowerCase().includes(needle))
      : all;
    // The design caps the long lists so every group stays reachable without scrolling.
    const caps: Partial<Record<Result['group'], number>> = { Posts: 5, Accounts: 3 };
    const seen: Partial<Record<Result['group'], number>> = {};
    return hits.filter((r) => {
      const cap = caps[r.group];
      if (cap === undefined) return true;
      const n = (seen[r.group] ?? 0) + 1;
      seen[r.group] = n;
      return n <= cap;
    });
  }, [d, q, router]);

  const close = useCallback(() => {
    setOpen(false);
    setQ('');
    setActive(0);
  }, []);

  useEffect(() => {
    const onKey = (e: KeyboardEvent) => {
      if ((e.metaKey || e.ctrlKey) && e.key.toLowerCase() === 'k') {
        e.preventDefault();
        setOpen(true);
      }
    };
    const onOpen = () => setOpen(true);
    document.addEventListener('keydown', onKey);
    window.addEventListener(SEARCH_EVENT, onOpen);
    return () => {
      document.removeEventListener('keydown', onKey);
      window.removeEventListener(SEARCH_EVENT, onOpen);
    };
  }, []);

  useEffect(() => {
    if (open) input.current?.focus();
  }, [open]);

  const pick = (r: Result) => {
    close();
    r.run();
  };

  const onKeyDown = (e: React.KeyboardEvent) => {
    if (e.key === 'Escape') close();
    else if (e.key === 'ArrowDown') {
      e.preventDefault();
      setActive((i) => (i + 1) % Math.max(1, results.length));
    } else if (e.key === 'ArrowUp') {
      e.preventDefault();
      setActive((i) => (i - 1 + results.length) % Math.max(1, results.length));
    } else if (e.key === 'Enter' && results[active]) pick(results[active]);
  };

  const groups = ['Posts', 'Accounts', 'Actions', 'Go to'] as const;

  return (
    <>
      <button
        type="button"
        className={styles.trigger}
        onClick={() => setOpen(true)}
        aria-label="Search"
      >
        <svg
          width="14"
          height="14"
          viewBox="0 0 16 16"
          fill="none"
          stroke="currentColor"
          strokeWidth="1.6"
          aria-hidden="true"
        >
          <circle cx="7" cy="7" r="4.5" />
          <path d="M10.5 10.5L14 14" />
        </svg>
        <span className={styles.triggerText}>Search posts, accounts…</span>
        <kbd className={styles.kbd}>⌘K</kbd>
      </button>

      {open && (
        <div className={styles.scrim} onClick={close}>
          <div
            className={styles.palette}
            role="dialog"
            aria-label="Search"
            onClick={(e) => e.stopPropagation()}
          >
            <div className={styles.inputRow}>
              <input
                ref={input}
                className={styles.input}
                value={q}
                onChange={(e) => {
                  setQ(e.target.value);
                  setActive(0);
                }}
                onKeyDown={onKeyDown}
                placeholder="Search posts, accounts, or jump to a screen…"
                aria-label="Search"
              />
              <kbd className={styles.kbd}>esc</kbd>
            </div>
            <div className={styles.results}>
              {results.length === 0 && <div className={styles.empty}>No matches for “{q}”</div>}
              {groups.map((g) => {
                const rows = results.filter((r) => r.group === g);
                if (!rows.length) return null;
                return (
                  <div key={g}>
                    <div className={styles.groupHead}>{g}</div>
                    {rows.map((r) => {
                      const i = results.indexOf(r);
                      return (
                        <button
                          key={r.id}
                          type="button"
                          className={`${styles.row} ${i === active ? styles.rowActive : ''}`}
                          onMouseEnter={() => setActive(i)}
                          onClick={() => pick(r)}
                        >
                          {r.icon}
                          <span className={styles.rowText}>{r.text}</span>
                          {r.meta && <span className={styles.rowMeta}>{r.meta}</span>}
                        </button>
                      );
                    })}
                  </div>
                );
              })}
            </div>
          </div>
        </div>
      )}
    </>
  );
}
