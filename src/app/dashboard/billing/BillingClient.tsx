'use client';

import { useState } from 'react';

import { Button, InlineAlert, StatCard } from '@/components/ds';
import Accordion from '@/components/ds/data/Accordion';
import { apiBrowser } from '@/lib/api/browser';
import { ApiError } from '@/lib/api/errors';
import { TRIAL_DAYS } from '@/lib/trial';

import { useDashboard } from '../DashboardContext';
import { useMounted } from '../calendar/CalendarClient';
import styles from './billing.module.css';

/** The plan that covers the workspace: the owner's own subscription, shown read-only to admins. */
export interface BillingPlan {
  /** Stripe status once subscribed, else trialing / trial_expired / none. */
  status: string;
  onTrial: boolean;
  trialEndsAt: string | null;
  /** Set when a cancelled subscription stops. */
  endsAt: string | null;
  onGracePeriod: boolean;
}

export interface BillingData {
  /** Owner's email, only sent to admins (for the read-only banner). */
  ownerEmail: string | null;
  plan: BillingPlan;
  /** The owner has a Stripe customer, so the billing portal can open. */
  canManage: boolean;
  /** Return from Stripe Checkout (`?checkout=`). */
  checkout: 'success' | 'cancelled' | null;
}

const INCLUDED = [
  'Unlimited workspaces and brands',
  'Unlimited social accounts across 9 networks',
  'Unlimited scheduled and published posts',
  'Unlimited team members',
  'Every feature, including the AI assistant',
];

const FAQ = [
  {
    q: 'When will I be charged?',
    a: `Never during your ${TRIAL_DAYS}-day trial, and no card is needed for it. Once you subscribe, $49 is billed monthly in advance through Stripe.`,
  },
  {
    q: 'What happens when the trial ends?',
    a: 'Publishing pauses until you subscribe. Your workspaces, accounts, drafts and scheduled posts stay exactly where they are.',
  },
  {
    q: 'Is anything limited?',
    a: 'No. Workspaces, social accounts, posts and team members are all unlimited on the one plan.',
  },
  {
    q: 'Do team members pay?',
    a: "No. Everyone you invite to your workspaces is covered by the owner's plan.",
  },
  {
    q: 'Can I cancel?',
    a: 'Anytime. You keep access until the end of the billing period you paid for. Fees are non-refundable.',
  },
];

const longDate = (iso: string) =>
  new Date(iso).toLocaleDateString('en-US', { month: 'short', day: 'numeric', year: 'numeric' });

const DAY = 24 * 60 * 60 * 1000;

function isSubscribed(plan: BillingPlan): boolean {
  return !plan.onTrial && (['active', 'past_due'].includes(plan.status) || plan.onGracePeriod);
}

/** The first card: the trial countdown, or the subscription's state. */
function PlanCard({ plan }: { plan: BillingPlan }) {
  const [now] = useState(() => Date.now());
  // Dates and days left depend on the browser's clock and zone, which the server can't know.
  const mounted = useMounted();
  if (!mounted) return <StatCard label="Plan status" value="—" sub="Loading…" />;

  if (isSubscribed(plan)) {
    return (
      <StatCard
        label="Subscription"
        value={plan.status === 'past_due' ? 'Past due' : 'Active'}
        sub={plan.onGracePeriod && plan.endsAt ? `Cancelled · access until ${longDate(plan.endsAt)}` : 'Renews monthly through Stripe'}
      />
    );
  }

  const endsAt = plan.trialEndsAt;
  const daysLeft = endsAt ? Math.max(0, Math.ceil((Date.parse(endsAt) - now) / DAY)) : 0;
  const active = plan.onTrial && daysLeft > 0;
  return (
    <StatCard
      label={active ? 'Free trial' : endsAt ? 'Trial ended' : 'No plan'}
      value={
        <>
          {daysLeft}
          <span className={styles.muted}>/{TRIAL_DAYS} days</span>
        </>
      }
      sub={endsAt ? (active ? `Ends ${longDate(endsAt)} · no card needed` : `Ended ${longDate(endsAt)}`) : 'Subscribe to start publishing'}
    />
  );
}

/** `navigate` opens Stripe; tests replace it. */
export default function BillingClient({
  data,
  navigate = (url) => window.location.assign(url),
}: {
  data: BillingData;
  navigate?: (url: string) => void;
}) {
  const { isOwner } = useDashboard();
  const { plan } = data;
  const [busy, setBusy] = useState<'checkout' | 'portal' | null>(null);
  const [error, setError] = useState<string | null>(null);
  const subscribed = isSubscribed(plan);
  const paused = !subscribed && !plan.onTrial;

  /** Checkout and the portal both answer with a Stripe URL to open. */
  const openStripe = async (kind: 'checkout' | 'portal') => {
    setBusy(kind);
    setError(null);
    try {
      const { data: session } = await apiBrowser.post<{ data: { url: string } }>(`/api/v1/billing/${kind}`);
      navigate(session.url);
    } catch (e) {
      setError(e instanceof ApiError && e.status !== 0 ? e.message : "We couldn't reach Stripe. Try again in a moment.");
      setBusy(null);
    }
  };

  return (
    <>
      {!isOwner && (
        <InlineAlert tone="info">
          This workspace is covered by {data.ownerEmail ?? 'the owner'}&apos;s plan. Only the owner
          manages billing.
        </InlineAlert>
      )}
      {data.checkout === 'success' && (
        <InlineAlert tone="success">
          Thanks for subscribing. Stripe can take a few seconds to confirm; refresh if the plan still shows the trial.
        </InlineAlert>
      )}
      {data.checkout === 'cancelled' && <InlineAlert tone="info">Checkout was cancelled. Nothing was charged.</InlineAlert>}
      {paused && (
        <InlineAlert tone="blocking">
          {plan.trialEndsAt ? 'The free trial has ended.' : 'There is no active plan.'} Publishing is paused until you subscribe.
        </InlineAlert>
      )}
      {plan.status === 'past_due' && (
        <InlineAlert tone="danger">Your last payment failed. Update your card in the billing portal to keep publishing.</InlineAlert>
      )}
      {error && <InlineAlert tone="danger">{error}</InlineAlert>}

      <div className={styles.stats}>
        <PlanCard plan={plan} />
        <StatCard
          label="Plan"
          value={
            <>
              $49<span className={styles.muted}>/month</span>
            </>
          }
          sub="One plan, billed monthly"
        />
        <StatCard label="Limits" value="None" sub="Everything is unlimited" />
      </div>

      {isOwner && (
        <div className={styles.actions}>
          {!subscribed && (
            <Button loading={busy === 'checkout'} disabled={busy !== null} onClick={() => void openStripe('checkout')}>
              Subscribe for $49/month
            </Button>
          )}
          {data.canManage && (
            <Button variant="secondary" loading={busy === 'portal'} disabled={busy !== null} onClick={() => void openStripe('portal')}>
              Manage billing
            </Button>
          )}
        </div>
      )}

      <div className={styles.grid}>
        <div className={styles.panel}>
          <div className={styles.panelHead}>
            <span className={styles.panelTitle}>What&apos;s included</span>
          </div>
          <ul className={styles.included}>
            {INCLUDED.map((item) => (
              <li key={item}>{item}</li>
            ))}
          </ul>
        </div>

        <div className={styles.faq}>
          <div className={styles.faqTitle}>How billing works</div>
          <Accordion items={FAQ} />
        </div>
      </div>
    </>
  );
}
