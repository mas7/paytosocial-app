'use client';

import { useState } from 'react';

import { Button, useToast } from '@/components/ds';
import { apiBrowser } from '@/lib/api/browser';
import type { Impersonator } from '@/lib/api/contracts';
import { ApiError } from '@/lib/api/errors';

import styles from './shell.module.css';

/**
 * Shown on every dashboard page while a platform admin is signed in as a customer. Stopping returns the
 * session to the admin; the full reload picks up the new session and CSRF token.
 */
export default function ImpersonationBanner({
  user,
  impersonator,
  navigate = (url) => window.location.assign(url),
}: {
  user: { name: string; email: string };
  impersonator: Impersonator;
  /** Tests replace it; jsdom can't navigate. */
  navigate?: (url: string) => void;
}) {
  const toast = useToast();
  const [busy, setBusy] = useState(false);
  const who = user.name && user.name !== user.email ? `${user.name} (${user.email})` : user.email;

  const stop = async () => {
    setBusy(true);
    try {
      await apiBrowser.delete('/api/v1/admin/impersonation');
      navigate('/dashboard/admin/users');
    } catch (e) {
      if (e instanceof ApiError && e.status === 401 && e.code === 'UNAUTHENTICATED') {
        // The server already ended the session (the admin was revoked); retrying can't help.
        toast({ title: 'Your session has ended', description: 'Sign in again to continue.', tone: 'error' });
        navigate('/auth/sign-in?callbackUrl=/dashboard');
        return;
      }
      toast({
        title: "Couldn't stop impersonating",
        description: e instanceof ApiError ? e.message : 'Try again.',
        tone: 'error',
      });
      setBusy(false);
    }
  };

  return (
    <section className={styles.impersonation} aria-label="Impersonation">
      <p>
        You are signed in as <b>{who}</b> on behalf of <b>{impersonator.email}</b>
      </p>
      <Button size="sm" variant="secondary" loading={busy} onClick={() => void stop()}>
        Stop impersonating
      </Button>
    </section>
  );
}
