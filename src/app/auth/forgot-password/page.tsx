'use client';
import { useState } from 'react';

import Link from 'next/link';

import { Button, InlineAlert, Input } from '@/components/ds';
import { authClient } from '@/lib/auth-client';

import AuthShell from '../AuthShell';
import styles from '../auth.module.css';

export default function ForgotPasswordPage() {
  const [email, setEmail] = useState('');
  const [sentTo, setSentTo] = useState<string | null>(null);
  const [error, setError] = useState<string | null>(null);
  const [loading, setLoading] = useState(false);

  const onSubmit = async (e: React.FormEvent) => {
    e.preventDefault();
    if (loading) return;
    setError(null);
    setLoading(true);
    const { error } = await authClient.requestPasswordReset({ email });
    setLoading(false);
    // Unknown emails get the same answer as known ones, so the form never reveals who has an account.
    if (error && (error.status === 429 || error.status === 0)) {
      setError(error.message);
      return;
    }
    setSentTo(email);
  };

  return (
    <AuthShell variant="sign-in">
      <div className={styles.card}>
        <div className={styles.header}>
          <h1 className={styles.title}>Reset your password.</h1>
          <p className={styles.subtitle}>We&apos;ll email you a link to choose a new one.</p>
        </div>

        {sentTo ? (
          <InlineAlert tone="success">
            If an account uses {sentTo}, a reset link is on its way. The link works for 60 minutes.
          </InlineAlert>
        ) : (
          <form onSubmit={onSubmit} className={styles.form} noValidate>
            {error && <InlineAlert tone="danger">{error}</InlineAlert>}
            <Input
              id="email"
              label="Email"
              type="email"
              placeholder="you@studio.com"
              autoComplete="email"
              value={email}
              onChange={(e) => setEmail(e.target.value)}
              disabled={loading}
              required
            />
            <Button type="submit" loading={loading}>
              {loading ? 'Sending' : 'Send reset link'}
            </Button>
          </form>
        )}

        <div className={styles.footer}>
          Remembered it?{' '}
          <Link href="/auth/sign-in" className={styles.link}>
            Sign in
          </Link>
        </div>
      </div>
    </AuthShell>
  );
}
