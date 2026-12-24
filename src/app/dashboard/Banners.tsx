'use client';

import type { ReactNode } from 'react';

import { usePathname } from 'next/navigation';

import { Button, InlineAlert, useToast } from '@/components/ds';
import { PLATFORM_NAMES } from '@/components/sections/hero-plan/platforms';
import { apiBrowser } from '@/lib/api/browser';
import type { DashboardTrial } from '@/lib/dashboard-context';

import { type DashboardValue, useDashboard } from './DashboardContext';
import styles from './shell.module.css';

/**
 * Route-aware alerts: scheduled posts going to channels that need
 * reconnecting or that PayToSocial lost access to, disconnected accounts,
 * expiring tokens, billing notices. Rendered by PageHeader so they sit under
 * the page title, as in the design.
 */
export default function Banners() {
  const d = useDashboard();
  const toast = useToast();
  const pathname = usePathname();
  const home = pathname === '/dashboard';
  const onAccounts = pathname.startsWith('/dashboard/accounts');
  const { needsReconnect, lostAccess } = d.unhealthyScheduledPosts;
  const down = d.accounts.find((a) => a.health === 'down');
  // A login that needs reconnecting also reads as "warn"; that is not a token about to expire.
  const warn = d.accounts.find((a) => a.health === 'warn' && !a.needsReconnect);
  const toAccounts = () => window.location.assign('/dashboard/accounts');
  const out: ReactNode[] = [];

  // The owner's plan comes first and shows on every page: nothing publishes until it is fixed.
  if (d.plan && !d.plan.canPublish) {
    out.push(
      <PlanBanner
        key="plan"
        d={d}
        onResend={async () => {
          const sent = await apiBrowser.post('/email/verification-notification').then(
            () => true,
            () => false
          );
          toast(
            sent
              ? { title: 'Verification email sent', description: `Check ${d.user.email}.`, tone: 'success' }
              : { title: "Couldn't send the email", description: 'Try again in a minute.', tone: 'error' }
          );
        }}
      />
    );
  }

  if (needsReconnect > 0 && !onAccounts) {
    out.push(
      <InlineAlert key="needs-reconnect" tone="danger" action={d.canPost ? { label: 'Reconnect', onClick: toAccounts } : undefined}>
        <b>{scheduledPosts(needsReconnect)} going to channels that need reconnecting.</b>
      </InlineAlert>
    );
  }
  if (lostAccess > 0 && !onAccounts) {
    out.push(
      <InlineAlert key="lost-access" tone="danger" action={d.canPost ? { label: 'Review', onClick: toAccounts } : undefined}>
        <b>{scheduledPosts(lostAccess)} going to channels PayToSocial has lost access to.</b>
      </InlineAlert>
    );
  }
  if (down && !onAccounts && needsReconnect === 0 && lostAccess === 0) {
    out.push(
      <InlineAlert
        key="down"
        tone="danger"
        action={d.canPost ? { label: 'Reconnect', onClick: toAccounts } : undefined}
      >
        <b>
          {PLATFORM_NAMES[down.platform]} {down.handle} is disconnected.
        </b>{' '}
        {down.scheduled > 0
          ? `${down.scheduled} scheduled post${down.scheduled === 1 ? '' : 's'} will fail unless you reconnect.`
          : 'Reconnect it to publish there again.'}
      </InlineAlert>
    );
  }
  if (warn && home) {
    out.push(
      <InlineAlert key="warn" tone="warning">
        <b>
          {PLATFORM_NAMES[warn.platform]} {warn.handle} token expires soon.
        </b>{' '}
        We&apos;ll try to refresh it automatically.
      </InlineAlert>
    );
  }
  if (d.isMember && home && d.billedTo) {
    out.push(
      <InlineAlert key="bill" tone="info">
        This workspace is covered by <b>{d.billedTo}</b>&apos;s plan.
      </InlineAlert>
    );
  }
  if (d.isOwner && !d.subscribed && d.trial.active && trialEndingSoon(d.trial) && (home || pathname === '/dashboard/posts')) {
    out.push(
      <div key="trial" className={styles.cardBanner}>
        <span>
          {d.trial.active ? (
            <>
              <b>
                Your free trial ends in {d.trial.daysLeft} day{d.trial.daysLeft === 1 ? '' : 's'}.
              </b>{' '}
              Subscribe for $49/month to keep publishing.
            </>
          ) : (
            <>
              <b>Your free trial has ended.</b> Subscribe for $49/month to keep publishing.
            </>
          )}
        </span>
        <Button size="sm" variant="secondary" href="/dashboard/billing">
          View plan
        </Button>
      </div>
    );
  }
  return out.length ? <div className={styles.banners}>{out}</div> : null;
}

/** "3 scheduled posts are" / "1 scheduled post is". */
function scheduledPosts(count: number): string {
  return count === 1 ? '1 scheduled post is' : `${count} scheduled posts are`;
}

/** The last week of the trial. */
function trialEndingSoon(trial: DashboardTrial): boolean {
  return trial.daysLeft <= 7;
}

/** Why the workspace cannot publish, with the one action that fixes it for this person. */
function PlanBanner({ d, onResend }: { d: DashboardValue; onResend: () => void }) {
  const plan = d.plan!;
  const owner = plan.ownerName && plan.ownerEmail ? `${plan.ownerName} (${plan.ownerEmail})` : (plan.ownerEmail ?? 'the owner');

  if (plan.blockedReason === 'email_verification_required') {
    return d.isOwner ? (
      <InlineAlert tone="blocking" action={{ label: 'Resend email', onClick: onResend }}>
        <b>Verify your email to start publishing.</b> We sent a link to {d.user.email}. Until then you can
        draft and schedule, but nothing is posted.
      </InlineAlert>
    ) : (
      <InlineAlert tone="info">
        Publishing starts once {plan.ownerName ?? 'the owner'} verifies their email. You can draft and
        schedule in the meantime.
      </InlineAlert>
    );
  }

  return d.isOwner ? (
    <div className={styles.cardBanner}>
      <span>
        <b>Publishing is paused.</b> {d.trial.active || d.subscribed ? 'Your plan has ended' : 'Your free trial has ended'}
        . Subscribe to resume; your posts and accounts are safe.
      </span>
      <Button size="sm" href="/dashboard/billing">
        Subscribe
      </Button>
    </div>
  ) : (
    <InlineAlert tone="blocking">
      Publishing is paused until {owner} renews their plan. Your posts and accounts are safe.
    </InlineAlert>
  );
}
