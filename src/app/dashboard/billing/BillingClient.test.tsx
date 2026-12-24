import { render, screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';

import { ToastProvider } from '@/components/ds';
import { apiBrowser } from '@/lib/api/browser';
import { ApiError } from '@/lib/api/errors';

import BillingClient, { type BillingData } from './BillingClient';

let isOwner = true;

jest.mock('../DashboardContext', () => ({
  useDashboard: () => ({ isOwner }),
}));
jest.mock('@/lib/api/browser', () => ({ apiBrowser: { post: jest.fn() } }));
const post = apiBrowser.post as jest.Mock;

const assign = jest.fn();
const onTrial: BillingData = {
  ownerEmail: null,
  plan: { status: 'trialing', onTrial: true, trialEndsAt: '2026-10-31T10:00:00.000Z', endsAt: null, onGracePeriod: false },
  canManage: false,
  checkout: null,
};

function view(data: BillingData) {
  return render(
    <ToastProvider>
      <BillingClient data={data} navigate={assign} />
    </ToastProvider>
  );
}

beforeEach(() => {
  jest.clearAllMocks();
  isOwner = true;
  jest.useFakeTimers({ advanceTimers: true }).setSystemTime(new Date('2026-10-09T10:00:00.000Z'));
});

afterEach(() => {
  jest.useRealTimers();
});

it('shows the single plan and the remaining trial without any per-post pricing', () => {
  view(onTrial);

  expect(screen.getByText('$49')).toBeVisible();
  expect(screen.getByText('22')).toBeVisible();
  expect(screen.getByText(/Ends Oct 31/)).toBeVisible();
  expect(screen.getByText('Unlimited workspaces and brands')).toBeVisible();
  expect(screen.queryByText(/0\.75|free posts?|Add card|Transactions/i)).not.toBeInTheDocument();
});

it('sends an owner to Stripe Checkout to subscribe', async () => {
  post.mockResolvedValue({ data: { url: 'https://checkout.stripe.test/session' } });
  view(onTrial);

  await userEvent.click(screen.getByRole('button', { name: 'Subscribe for $49/month' }));

  expect(post).toHaveBeenCalledWith('/api/v1/billing/checkout');
  await waitFor(() => expect(assign).toHaveBeenCalledWith('https://checkout.stripe.test/session'));
});

it('explains a refused checkout instead of leaving the page', async () => {
  post.mockRejectedValue(new ApiError(409, 'You already have an active subscription.', 'ALREADY_SUBSCRIBED', 'billing_error', null, {}));
  view(onTrial);

  await userEvent.click(screen.getByRole('button', { name: 'Subscribe for $49/month' }));

  expect(await screen.findByText('You already have an active subscription.')).toBeVisible();
  expect(assign).not.toHaveBeenCalled();
});

it('shows an active plan and opens the Stripe portal to manage it', async () => {
  post.mockResolvedValue({ data: { url: 'https://billing.stripe.test/portal' } });
  view({ ...onTrial, plan: { status: 'active', onTrial: false, trialEndsAt: null, endsAt: null, onGracePeriod: false }, canManage: true });

  expect(screen.getByText('Active')).toBeVisible();
  expect(screen.queryByRole('button', { name: /Subscribe/ })).not.toBeInTheDocument();
  await userEvent.click(screen.getByRole('button', { name: 'Manage billing' }));

  expect(post).toHaveBeenCalledWith('/api/v1/billing/portal');
  await waitFor(() => expect(assign).toHaveBeenCalledWith('https://billing.stripe.test/portal'));
});

it('says when a cancelled plan stops and when a payment failed', () => {
  const { unmount } = view({ ...onTrial, plan: { status: 'active', onTrial: false, trialEndsAt: null, endsAt: '2026-11-01T00:00:00.000Z', onGracePeriod: true }, canManage: true });
  expect(screen.getByText(/Cancelled · access until Nov 1, 2026/)).toBeVisible();
  unmount();

  view({ ...onTrial, plan: { status: 'past_due', onTrial: false, trialEndsAt: null, endsAt: null, onGracePeriod: false }, canManage: true });
  expect(screen.getByRole('alert')).toHaveTextContent('Your last payment failed');
});

it('explains that publishing pauses once the trial has ended', () => {
  view({ ...onTrial, plan: { status: 'trial_expired', onTrial: false, trialEndsAt: '2026-10-01T10:00:00.000Z', endsAt: null, onGracePeriod: false } });

  expect(screen.getByText('Trial ended')).toBeVisible();
  expect(screen.getByRole('alert')).toHaveTextContent('Publishing is paused until you subscribe');
  expect(screen.getByRole('button', { name: 'Subscribe for $49/month' })).toBeVisible();
});

it('confirms a finished checkout and a cancelled one', () => {
  const { unmount } = view({ ...onTrial, checkout: 'success' });
  expect(screen.getByText(/Thanks for subscribing/)).toBeVisible();
  unmount();

  view({ ...onTrial, checkout: 'cancelled' });
  expect(screen.getByText(/Checkout was cancelled/)).toBeVisible();
});

it('shows admins the owner plan without billing controls', () => {
  isOwner = false;
  view({ ...onTrial, ownerEmail: 'owner@acme.test' });

  expect(screen.getByText(/covered by owner@acme\.test/)).toBeVisible();
  expect(screen.getByText('22')).toBeVisible();
  expect(screen.queryByRole('button', { name: /Subscribe|Manage billing/ })).not.toBeInTheDocument();
});

it('answers the subscription questions in the FAQ', () => {
  view(onTrial);

  expect(screen.getByRole('button', { name: 'Do team members pay?' })).toBeVisible();
  expect(screen.getByRole('button', { name: 'What happens when the trial ends?' })).toBeVisible();
});
