'use client';
import { Suspense, useState } from 'react';

import Link from 'next/link';
import { useRouter, useSearchParams } from 'next/navigation';

import { Button, InlineAlert, PasswordInput } from '@/components/ds';
import { authClient } from '@/lib/auth-client';

import AuthShell from '../AuthShell';
import styles from '../auth.module.css';

function ResetPasswordForm() {
  const router = useRouter();
  const params = useSearchParams();
  const token = params.get('token');
  const email = params.get('email');
  const [password, setPassword] = useState('');
  const [error, setError] = useState<string | null>(null);
  const [loading, setLoading] = useState(false);

  if (!token || !email) {
    return (
      <>
        <InlineAlert tone="danger">This reset link is incomplete. Request a new one and use the latest email.</InlineAlert>
        <div className={styles.footer}>
          <Link href="/auth/forgot-password" className={styles.link}>
            Request a new link
          </Link>
        </div>
      </>
    );
  }

  const onSubmit = async (e: React.FormEvent) => {
    e.preventDefault();
    if (loading) return;
    setError(null);
    setLoading(true);
    const { error } = await authClient.resetPassword({ token, email, password });
    setLoading(false);
    if (error) {
      setError(error.message);
      return;
    }
    router.push('/auth/sign-in?reset=1');
  };

  return (
    <form onSubmit={onSubmit} className={styles.form} noValidate>
      {error && <InlineAlert tone="danger">{error}</InlineAlert>}
      <PasswordInput
        id="password"
        label="New password"
        value={password}
        onChange={(e) => {
          setPassword(e.target.value);
          setError(null);
        }}
        autoComplete="new-password"
        disabled={loading}
        required
        minLength={8}
      />
      <Button type="submit" loading={loading}>
        {loading ? 'Saving' : 'Set new password'}
      </Button>
    </form>
  );
}

export default function ResetPasswordPage() {
  return (
    <AuthShell variant="sign-in">
      <div className={styles.card}>
        <div className={styles.header}>
          <h1 className={styles.title}>Choose a new password.</h1>
          <p className={styles.subtitle}>Use at least 8 characters.</p>
        </div>
        <Suspense>
          <ResetPasswordForm />
        </Suspense>
      </div>
    </AuthShell>
  );
}
