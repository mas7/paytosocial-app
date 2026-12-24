'use client';

import { type ReactNode, useEffect, useState } from 'react';

import dynamic from 'next/dynamic';
import { usePathname, useRouter } from 'next/navigation';

import { Button, Drawer, Modal, ToastProvider } from '@/components/ds';
import { useWorkspace } from '@/contexts/WorkspaceContext';
import { onSessionEnded } from '@/lib/api/browser';

import {
  ASSISTANT_EVENT,
  DashboardProvider,
  type DashboardSession,
  useDashboard,
} from './DashboardContext';
import ImpersonationBanner from './ImpersonationBanner';
import Sidebar from './Sidebar';
import Topbar from './Topbar';
import styles from './shell.module.css';

const AssistantButton = dynamic(
  () => import('@/components/assistant').then((m) => m.AssistantButton),
  { ssr: false }
);

const SHORTCUTS: [string[], string][] = [
  [['N'], 'New post'],
  [['A'], 'Open assistant'],
  [['⌘', 'K'], 'Search'],
  [['⌘', '↵'], 'Publish or schedule (in composer)'],
  [['esc'], 'Close / go back'],
  [['?'], 'This list'],
];

function isTyping(e: KeyboardEvent) {
  const t = e.target as HTMLElement | null;
  const tag = t?.tagName?.toLowerCase();
  return tag === 'input' || tag === 'textarea' || tag === 'select' || !!t?.isContentEditable;
}

/** Sidebar + topbar frame, banners, keyboard shortcuts, toasts and the assistant launcher. */
export default function DashboardShell({
  session,
  children,
}: {
  session: DashboardSession;
  children: ReactNode;
}) {
  return (
    <ToastProvider>
      <DashboardProvider session={session}>
        <Frame>{children}</Frame>
      </DashboardProvider>
    </ToastProvider>
  );
}

function Frame({ children }: { children: ReactNode }) {
  const d = useDashboard();
  const router = useRouter();
  const pathname = usePathname();
  const { isSwitching, setIsSwitching, activeWorkspace } = useWorkspace();
  const [shortcuts, setShortcuts] = useState(false);
  const [navigation, setNavigation] = useState(false);

  // A request found the session gone (signed out elsewhere, or an impersonation was revoked): sign in again.
  useEffect(() => onSessionEnded(() => window.location.assign('/auth/sign-in?callbackUrl=/dashboard')), []);

  // The server has caught up with the workspace the user switched to.
  useEffect(() => {
    if (isSwitching && activeWorkspace?.id && d.workspace?.id === activeWorkspace.id) {
      const t = setTimeout(() => setIsSwitching(false), 150);
      return () => clearTimeout(t);
    }
  }, [isSwitching, activeWorkspace?.id, d.workspace?.id, setIsSwitching]);

  useEffect(() => {
    const onKey = (e: KeyboardEvent) => {
      if (e.metaKey || e.ctrlKey || e.altKey || isTyping(e)) return;
      if (e.key === '?') setShortcuts(true);
      else if (
        e.key.toLowerCase() === 'n' &&
        d.canPost &&
        !pathname.startsWith('/dashboard/posts/new')
      )
        router.push('/dashboard/posts/new');
      else if (e.key.toLowerCase() === 'a')
        window.dispatchEvent(new CustomEvent(ASSISTANT_EVENT, { detail: {} }));
    };
    document.addEventListener('keydown', onKey);
    return () => document.removeEventListener('keydown', onKey);
  }, [d.canPost, pathname, router]);

  return (
    <div className={styles.shell}>
      <Sidebar />
      <div className={styles.main}>
        {d.impersonator && <ImpersonationBanner user={d.user} impersonator={d.impersonator} />}
        <Topbar navigationOpen={navigation} onOpenNavigation={() => setNavigation(true)} />
        <div className={styles.content} key={d.workspace?.id}>
          {isSwitching ? <div className={styles.switching}>Switching workspace…</div> : children}
        </div>
      </div>

      {!d.staffConsole && <AssistantButton />}

      <Drawer open={navigation} onClose={() => setNavigation(false)} title="Navigation" width={280}>
        <Sidebar mobile onNavigate={() => setNavigation(false)} />
      </Drawer>

      <Modal
        open={shortcuts}
        onClose={() => setShortcuts(false)}
        title="Keyboard shortcuts"
        footer={
          <Button variant="secondary" onClick={() => setShortcuts(false)}>
            Done
          </Button>
        }
      >
        <div className={styles.shortcuts}>
          {SHORTCUTS.map(([keys, label]) => (
            <div key={label} className={styles.shortcut}>
              <span>{label}</span>
              <span className={styles.keys}>
                {keys.map((k) => (
                  <kbd key={k}>{k}</kbd>
                ))}
              </span>
            </div>
          ))}
        </div>
      </Modal>
    </div>
  );
}
