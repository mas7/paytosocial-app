import { useRouter } from 'next/navigation';

import { render, screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';

import { ToastProvider } from '@/components/ds';
import { apiBrowser } from '@/lib/api/browser';
import type { ApiDestination } from '@/lib/api/contracts';
import { ApiError } from '@/lib/api/errors';

import AddChannelsClient from './AddChannelsClient';

jest.mock('../../PageHeader', () => ({
  __esModule: true,
  default: ({ title, subline }: { title: string; subline?: string }) => (
    <>
      <h1>{title}</h1>
      <p>{subline}</p>
    </>
  ),
}));
jest.mock('@/lib/api/browser', () => ({ apiBrowser: { get: jest.fn(), post: jest.fn() } }));
const api = apiBrowser as jest.Mocked<typeof apiBrowser>;
const push = jest.fn();
const base = '/api/v1/workspaces/workspace-1';

const destination = (overrides: Partial<ApiDestination>): ApiDestination => ({
  external_id: 'page-1',
  platform: 'facebook',
  kind: 'page',
  name: 'Corner Bakery',
  handle: 'cornerbakery',
  avatar_url: 'https://cdn.test/bakery.jpg',
  can_publish: true,
  reason: null,
  channel_id: null,
  ...overrides,
});

const destinations = [
  destination({}),
  destination({ external_id: 'page-2', name: 'Side Cafe', handle: null, avatar_url: null }),
  destination({ external_id: 'page-3', name: 'Old Shop', channel_id: 'channel-3' }),
  destination({ external_id: 'page-4', name: 'Read Only', can_publish: false, reason: 'You need the Create content task on this Page' }),
];

function view(platform = 'facebook') {
  return render(
    <ToastProvider>
      <AddChannelsClient workspaceId="workspace-1" connectionId="login-1" platform={platform} loginName="Dana Rivera" />
    </ToastProvider>
  );
}

const row = (name: string) => screen.getByRole('checkbox', { name });

beforeEach(() => {
  jest.clearAllMocks();
  (useRouter as jest.Mock).mockReturnValue({ push });
  api.get.mockResolvedValue({ success: true, data: { destinations } });
});

it('names the network, what is being picked and whose account it comes from', async () => {
  view();

  expect(screen.getByRole('heading', { name: 'Add Facebook Pages' })).toBeVisible();
  expect(screen.getByText(/From Dana Rivera's Facebook account/)).toBeVisible();
  expect(await screen.findByRole('checkbox', { name: 'Corner Bakery' })).toBeVisible();
  expect(api.get).toHaveBeenCalledWith(`${base}/connections/login-1/destinations?platform=facebook`);
});

it('lists each Page with its avatar and handle, without repeating a kind they all share', async () => {
  view();

  const bakery = await screen.findByRole('listitem', { name: 'Corner Bakery' });
  expect(within(bakery).getByText('@cornerbakery')).toBeVisible();
  expect(within(bakery).queryByText('Page')).not.toBeInTheDocument();
  expect(bakery.querySelector('[style*="bakery.jpg"]')).not.toBeNull();
  expect(row('Corner Bakery')).toBeEnabled();
});

it('labels each row with its kind when the kinds differ', async () => {
  api.get.mockResolvedValue({
    success: true,
    data: {
      destinations: [
        destination({ external_id: 'me', platform: 'linkedin', kind: 'profile', name: 'Dana Rivera' }),
        destination({ external_id: 'org', platform: 'linkedin', kind: 'organization', name: 'Acme' }),
      ],
    },
  });
  view('linkedin');

  expect(within(await screen.findByRole('listitem', { name: 'Acme' })).getByText('Company page')).toBeVisible();
  expect(screen.getByRole('heading', { name: 'Add LinkedIn pages' })).toBeVisible();
});

it('moves what is already added into its own section, with nothing to tick', async () => {
  view();

  const added = await screen.findByRole('region', { name: 'Already added' });
  expect(within(added).getByText('Old Shop')).toBeVisible();
  expect(within(added).queryByRole('checkbox')).not.toBeInTheDocument();
  expect(screen.queryByRole('checkbox', { name: 'Old Shop' })).not.toBeInTheDocument();
});

it('lists a Page it cannot publish to under Can\'t add, with the reason and nothing to tick', async () => {
  view();

  const blocked = await screen.findByRole('region', { name: "Can't add" });
  expect(within(blocked).getByText('Read Only')).toBeVisible();
  expect(within(blocked).getByText('You need the Create content task on this Page')).toBeVisible();
  expect(within(blocked).queryByRole('checkbox')).not.toBeInTheDocument();
});

it('replaces the form with what to do when nothing new can be added', async () => {
  api.get.mockResolvedValue({
    success: true,
    data: {
      destinations: [
        destination({ external_id: 'page-3', name: 'Old Shop', channel_id: 'channel-3' }),
        destination({ external_id: 'page-4', name: 'Read Only', can_publish: false, reason: 'You need the Create content task on this Page' }),
      ],
    },
  });
  api.post.mockResolvedValue({ success: true, data: { authorization_url: 'https://www.facebook.com/dialog/oauth' } });
  view();

  expect(await screen.findByText('Nothing new to add')).toBeVisible();
  expect(screen.queryByRole('button', { name: /^Add/ })).not.toBeInTheDocument();
  expect(screen.queryByRole('checkbox')).not.toBeInTheDocument();
  expect(screen.getByRole('region', { name: "Can't add" })).toHaveTextContent('Read Only');
  expect(screen.getByRole('region', { name: 'Already added' })).toHaveTextContent('Old Shop');
  await userEvent.click(screen.getByRole('button', { name: 'Sign in to Facebook again' }));

  await waitFor(() => expect(api.post).toHaveBeenCalledWith(`${base}/social-accounts/oauth/facebook`, { return_url: '/dashboard/accounts' }));
});

it('ticks a Page by clicking anywhere on its row', async () => {
  view();

  await userEvent.click(await screen.findByText('Side Cafe'));

  expect(row('Side Cafe')).toBeChecked();
  expect(screen.getByRole('button', { name: 'Add 1 Page' })).toBeEnabled();
});

it('selects every Page that can be added at once', async () => {
  view();

  await userEvent.click(await screen.findByRole('checkbox', { name: 'Select all' }));

  expect(row('Corner Bakery')).toBeChecked();
  expect(row('Side Cafe')).toBeChecked();
  expect(screen.queryByRole('checkbox', { name: 'Read Only' })).not.toBeInTheDocument();
  expect(screen.getByRole('button', { name: 'Add 2 Pages' })).toBeEnabled();

  await userEvent.click(screen.getByRole('checkbox', { name: 'Select all' }));
  expect(row('Corner Bakery')).not.toBeChecked();
});

it('adds only the ticked Pages, then returns to the accounts page', async () => {
  api.post.mockResolvedValue({ success: true, data: {} });
  view();

  await userEvent.click(await screen.findByRole('checkbox', { name: 'Side Cafe' }));
  await userEvent.click(row('Corner Bakery'));
  await userEvent.click(screen.getByRole('button', { name: 'Add 2 Pages' }));

  await waitFor(() =>
    expect(api.post).toHaveBeenCalledWith(`${base}/connections/login-1/channels`, {
      platform: 'facebook',
      external_ids: ['page-1', 'page-2'],
    })
  );
  expect(push).toHaveBeenCalledWith('/dashboard/accounts');
  expect(await screen.findByText('Added 2 Facebook Pages')).toBeVisible();
});

it('cannot add before anything is ticked', async () => {
  view();

  await screen.findByRole('checkbox', { name: 'Corner Bakery' });
  expect(screen.getByRole('button', { name: /^Add/ })).toBeDisabled();
});

it('keeps the screen and explains a refused add', async () => {
  api.post.mockRejectedValue(new ApiError(422, 'Invalid', 'VALIDATION_FAILED', null, null, { external_ids: ['You need the Create content task on this Page'] }));
  view();

  await userEvent.click(await screen.findByRole('checkbox', { name: 'Corner Bakery' }));
  await userEvent.click(screen.getByRole('button', { name: /^Add/ }));

  expect(await screen.findByText('You need the Create content task on this Page', { selector: '[role="alert"] *, [role="alert"]' })).toBeVisible();
  expect(push).not.toHaveBeenCalled();
});

it('cancels without adding anything', async () => {
  view();

  await screen.findByRole('checkbox', { name: 'Corner Bakery' });
  await userEvent.click(screen.getByRole('button', { name: 'Cancel' }));

  expect(push).toHaveBeenCalledWith('/dashboard/accounts');
  expect(api.post).not.toHaveBeenCalled();
});

it('explains how to add a Page that is missing from the list', async () => {
  api.post.mockResolvedValue({ success: true, data: { authorization_url: 'https://www.facebook.com/dialog/oauth' } });
  view();

  await screen.findByRole('checkbox', { name: 'Corner Bakery' });
  expect(screen.getByText(/Missing a Page\?/)).toBeVisible();
  await userEvent.click(screen.getByRole('button', { name: 'Sign in to Facebook again' }));

  await waitFor(() => expect(api.post).toHaveBeenCalledWith(`${base}/social-accounts/oauth/facebook`, { return_url: '/dashboard/accounts' }));
});

it('explains an empty list and offers to sign in again', async () => {
  api.get.mockResolvedValue({ success: true, data: { destinations: [] } });
  api.post.mockResolvedValue({ success: true, data: { authorization_url: 'https://www.facebook.com/dialog/oauth' } });
  view();

  expect(await screen.findByText('No Pages to add from this account')).toBeVisible();
  expect(screen.getByText(/Facebook only lists the Pages you ticked when you approved PayToSocial/)).toBeVisible();
  await userEvent.click(screen.getByRole('button', { name: 'Sign in to Facebook again' }));

  await waitFor(() => expect(api.post).toHaveBeenCalledWith(`${base}/social-accounts/oauth/facebook`, { return_url: '/dashboard/accounts' }));
});

it('shows a loading list while the network answers', () => {
  api.get.mockReturnValue(new Promise(() => {}));
  view();

  expect(screen.getByRole('status', { name: 'Loading your Facebook Pages' })).toBeVisible();
});

it('says when the list could not be loaded and lets you try again', async () => {
  api.get.mockRejectedValueOnce(new ApiError(502, 'The social platform returned an invalid response.', 'INVALID_PLATFORM_PAYLOAD', null, null, {}));
  view();

  expect(await screen.findByText("Couldn't load your Facebook Pages")).toBeVisible();
  expect(screen.getByText('The social platform returned an invalid response.')).toBeVisible();
  expect(screen.getByRole('link', { name: 'Back to accounts' })).toHaveAttribute('href', '/dashboard/accounts');
  await userEvent.click(screen.getByRole('button', { name: 'Try again' }));

  expect(await screen.findByRole('listitem', { name: 'Corner Bakery' })).toBeVisible();
  expect(api.get).toHaveBeenCalledTimes(2);
});
