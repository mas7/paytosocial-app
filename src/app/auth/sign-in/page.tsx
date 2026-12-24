'use client';
import { Suspense, useState } from 'react';

import Link from 'next/link';
import { useRouter, useSearchParams } from 'next/navigation';

import { Button, InlineAlert, Input, PasswordInput } from '@/components/ds';
import { authClient } from '@/lib/auth-client';

import AuthShell from '../AuthShell';
import styles from '../auth.module.css';
import { safeCallbackUrl, withCallback } from '../callback';

function SignInForm() {
  const router = useRouter();
  const params = useSearchParams();
  const [email, setEmail] = useState('');
  const [password, setPassword] = useState('');
  const [error, setError] = useState<string | null>(null);
  const [loading, setLoading] = useState(false);

  const callback = safeCallbackUrl(params.get('callbackUrl'));
  const next = callback ?? '/dashboard';

  const onSubmit = async (e: React.FormEvent) => {
    e.preventDefault();
    if (loading) return;
    setError(null);
    setLoading(true);
    const { error } = await authClient.signIn.email({ email, password });
    setLoading(false);
    if (error) {
      setError(error.message ?? "That password doesn't match this email. Try again.");
      return;
    }
    router.push(next);
  };

  return (
    <div className={styles.card}>
      <div className={styles.header}>
        <h1 className={styles.title}>Welcome back.</h1>
        <p className={styles.subtitle}>Sign in to your workspaces.</p>
      </div>

      <form onSubmit={onSubmit} className={styles.form} noValidate>
        {params.get('reset') === '1' && !error && (
          <InlineAlert tone="success">Your password was changed. Sign in with the new one.</InlineAlert>
        )}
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
        <PasswordInput
          id="password"
          label="Password"
          value={password}
          onChange={(e) => {
            setPassword(e.target.value);
            setError(null);
          }}
          autoComplete="current-password"
          disabled={loading}
          required
          minLength={8}
        />
        <Button type="submit" loading={loading}>
          {loading ? 'Signing in' : 'Sign in'}
        </Button>
        <Link href="/auth/forgot-password" className={styles.link}>
          Forgot password?
        </Link>
      </form>

      <div className={styles.footer}>
        New here?{' '}
        <Link href={withCallback('/auth/sign-up', callback)} className={styles.link}>
          Create an account
        </Link>
      </div>
    </div>
  );
}

export default function SignInPage() {
  return (
    <AuthShell variant="sign-in">
      <Suspense>
        <SignInForm />
      </Suspense>
    </AuthShell>
  );
}
