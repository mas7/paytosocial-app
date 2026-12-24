import type { Metadata } from 'next';
import { redirect } from 'next/navigation';

import type { Subscription } from '@/lib/api/contracts';
import { fetchPlan, fetchSubscription } from '@/lib/api/queries';
import { getDashboardContext, workspaceRequiredPath } from '@/lib/dashboard-context';

import PageHeader from '../PageHeader';
import BillingClient, { type BillingData, type BillingPlan } from './BillingClient';

export const metadata: Metadata = { title: 'Billing - PayToSocial' };
export const dynamic = 'force-dynamic';

const toPlan = (s: Omit<Subscription, 'can_manage'>): BillingPlan => ({
  status: s.status,
  onTrial: s.on_trial,
  trialEndsAt: s.trial_ends_at,
  endsAt: s.ends_at,
  onGracePeriod: s.on_grace_period,
});

export default async function BillingPage({ searchParams }: { searchParams: Promise<{ checkout?: string }> }) {
  const [ctx, { checkout }] = await Promise.all([getDashboardContext(), searchParams]);
  const ws = ctx.workspace;
  if (!ws) redirect(workspaceRequiredPath(ctx.platformPermissions));
  if (ctx.role !== 'owner' && ctx.role !== 'admin') redirect('/dashboard');

  const returned = checkout === 'success' || checkout === 'cancelled' ? checkout : null;
  let data: BillingData;

  if (ctx.role === 'owner') {
    // The owner's own subscription is the workspace plan, and only they can open Stripe.
    const subscription = await fetchSubscription();
    data = { ownerEmail: null, plan: toPlan(subscription), canManage: subscription.can_manage, checkout: returned };
  } else {
    const { owner, plan } = await fetchPlan(ws.id);
    data = {
      ownerEmail: owner?.email ?? null,
      plan: plan ? toPlan(plan) : { status: 'none', onTrial: false, trialEndsAt: null, endsAt: null, onGracePeriod: false },
      canManage: false,
      checkout: null,
    };
  }

  return (
    <>
      <PageHeader title="Billing" subline="$49/month · everything unlimited" />
      <BillingClient data={data} />
    </>
  );
}
