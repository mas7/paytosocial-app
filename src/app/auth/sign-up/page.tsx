'use client';
import { Suspense, useState } from 'react';

import Link from 'next/link';
import { useRouter, useSearchParams } from 'next/navigation';

import { Button, InlineAlert, Input, PasswordInput } from '@/components/ds';
import { authClient } from '@/lib/auth-client';

import AuthShell from '../AuthShell';
import styles from '../auth.module.css';
import { safeCallbackUrl, withCallback } from '../callback';

const STRENGTH_COLORS = [
  'var(--line-200)',
  'var(--danger)',
  'var(--warning-dot)',
  'var(--success)',
  'var(--success)',
];
const STRENGTH_LABELS = [
  'Use 8+ characters with a number or symbol',
  'Weak — add length and a symbol',
  'Fair — add a capital or number',
  'Good',
  'Strong',
];

function strength(pw: string) {
  return Math.min(4, +(pw.length >= 8) + +/[A-Z]/.test(pw) + +/\d/.test(pw) + +/[^\w]/.test(pw));
}

/** Mirrors the slug the server derives for the first workspace (email local part). */
function workspaceSlug(email: string) {
  const base = (email.split('@')[0] || 'workspace')
    .toLowerCase()
    .replace(/[^a-z0-9]+/g, '-')
    .replace(/^-|-$/g, '');
  return base || 'workspace';
}

export default function SignUpPage() {
  return (
    <AuthShell variant="sign-up">
      <Suspense>
        <SignUpForm />
      </Suspense>
    </AuthShell>
  );
}

function SignUpForm() {
  const router = useRouter();
  const callback = safeCallbackUrl(useSearchParams().get('callbackUrl'));
  const [name, setName] = useState('');
  const [email, setEmail] = useState('');
  const [password, setPassword] = useState('');
  const [error, setError] = useState<string | null>(null);
  const [loading, setLoading] = useState(false);

  const score = strength(password);

  const onSubmit = async (e: React.FormEvent) => {
    e.preventDefault();
    if (loading) return;
    setError(null);
    setLoading(true);
    const { error } = await authClient.signUp.email({ email, password, name });
    setLoading(false);
    if (error) {
      setError(error.message ?? 'Sign up failed');
      return;
    }
    router.push(callback ?? '/dashboard');
  };

  return (
    <div className={styles.card}>
      <div className={styles.header}>
        <h1 className={styles.title}>Create your account.</h1>
        <p className={styles.subtitle}>
          30 days free, then <span className={styles.mono}>$49</span>/month. Everything unlimited.
          No card today.
        </p>
      </div>

      <form onSubmit={onSubmit} className={styles.form} noValidate>
        {error && <InlineAlert tone="danger">{error}</InlineAlert>}
        <Input
          id="name"
          label="Your name"
          type="text"
          placeholder="Tom Merritt"
          autoComplete="name"
          value={name}
          onChange={(e) => setName(e.target.value)}
          disabled={loading}
          required
        />
        <Input
          id="email"
          label="Work email"
          aria-label="Work email"
          type="email"
          placeholder="you@studio.com"
          autoComplete="email"
          value={email}
          onChange={(e) => setEmail(e.target.value)}
          helper={
            <span className={styles.hintMono}>
              paytosocial.com/{workspaceSlug(email)} · names your first workspace
            </span>
          }
          disabled={loading}
          required
        />
        <div className={styles.field}>
          <PasswordInput
            id="password"
            label="Password"
            value={password}
            onChange={(e) => setPassword(e.target.value)}
            placeholder="At least 8 characters"
            autoComplete="new-password"
            disabled={loading}
            required
            minLength={8}
          />
          <div className={styles.strength} aria-hidden="true">
            {[0, 1, 2, 3].map((i) => (
              <span
                key={i}
                className={styles.strengthBar}
                style={{
                  background: i < score ? STRENGTH_COLORS[score] : 'var(--line-200)',
                }}
              />
            ))}
          </div>
          <span
            className={styles.hint}
            style={{ color: password ? STRENGTH_COLORS[score] : 'var(--ink-500)' }}
          >
            {STRENGTH_LABELS[password ? score : 0]}
          </span>
        </div>
        <Button type="submit" loading={loading}>
          {loading ? 'Creating your workspace' : 'Create account'}
        </Button>
      </form>

      <div className={styles.legal}>
        By continuing you agree to the{' '}
        <Link href="/terms" className={styles.link}>
          Terms
        </Link>{' '}
        and{' '}
        <Link href="/privacy" className={styles.link}>
          Privacy Policy
        </Link>
        .
        <br />
        Already have an account?{' '}
        <Link href={withCallback('/auth/sign-in', callback)} className={styles.link}>
          Sign in
        </Link>
      </div>
    </div>
  );
}
