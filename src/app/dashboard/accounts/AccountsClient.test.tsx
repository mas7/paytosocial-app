import { useRouter, useSearchParams } from 'next/navigation';

import { render, screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';

import { ToastProvider } from '@/components/ds';
import { apiBrowser } from '@/lib/api/browser';
import { ApiError } from '@/lib/api/errors';

import AccountsClient, { type AccountDto, type ConnectablePlatform, type LoginOption } from './AccountsClient';

let canPost = true;
const push = jest.fn();
const replace = jest.fn();
const refresh = jest.fn();

jest.mock('../DashboardContext', () => ({
  useDashboard: () => ({ canPost }),
}));
jest.mock('@/lib/api/browser', () => ({ apiBrowser: { post: jest.fn(), delete: jest.fn() } }));
const post = apiBrowser.post as jest.Mock;
const del = apiBrowser.delete as jest.Mock;
const base = '/api/v1/workspaces/workspace-1';

const accounts: AccountDto[] = [
  {
    id: 'healthy',
    platform: 'x',
    handle: '@acme',
    name: 'Acme',
    kind: 'Profile',
    avatarUrl: null,
    health: 'ok',
    tokenDaysLeft: 90,
    lastUsed: null,
    used: 'used 2d ago',
    scheduled: 1,
    connection: { id: 'login-x', name: 'Acme Team', provider: 'x' },
  },
  {
    id: 'warning',
    platform: 'li',
    handle: 'Acme Studio',
    name: 'Acme Studio',
    kind: 'Company page',
    avatarUrl: null,
    health: 'warn',
    tokenDaysLeft: 3,
    lastUsed: null,
    used: 'used 1d ago',
    scheduled: 2,
    connection: { id: 'login-li', name: 'Dana Rivera', provider: 'linkedin' },
  },
  {
    id: 'down',
    platform: 'tt',
    handle: '@studio',
    name: 'Studio',
    kind: 'Profile',
    avatarUrl: null,
    health: 'down',
    tokenDaysLeft: 0,
    lastUsed: null,
    used: 'never used',
    scheduled: 3,
    connection: { id: 'login-tt', name: 'Studio', provider: 'tiktok' },
  },
];

const allPlatforms: ConnectablePlatform[] = [
  { platform: 'x', connectable: true },
  { platform: 'li', connectable: true },
  { platform: 'fb', connectable: true },
  { platform: 'tt', connectable: true },
  { platform: 'sc', connectable: false },
];

function view(rows = accounts, platforms = allPlatforms, logins: LoginOption[] = []) {
  return render(
    <ToastProvider>
      <AccountsClient accounts={rows} logins={logins} workspaceId="workspace-1" platforms={platforms} />
    </ToastProvider>
  );
}

beforeAll(() => {
  HTMLDialogElement.prototype.showModal = function showModal() {
    this.setAttribute('open', '');
  };
  HTMLDialogElement.prototype.close = function close() {
    this.removeAttribute('open');
  };
});

beforeEach(() => {
  jest.clearAllMocks();
  canPost = true;
  (useRouter as jest.Mock).mockReturnValue({ push, replace, refresh });
  (useSearchParams as jest.Mock).mockReturnValue(new URLSearchParams());
});

it('filters account health and exposes accurate state counts', async () => {
  view();

  expect(screen.getByRole('tab', { name: /All 3/ })).toHaveAttribute('aria-selected', 'true');
  await userEvent.click(screen.getByRole('tab', { name: /Needs attention 2/ }));
  expect(screen.getByText('@studio')).toBeVisible();
  expect(screen.getByText('Acme Studio')).toBeVisible();
  expect(screen.queryByText('@acme')).not.toBeInTheDocument();

  await userEvent.click(screen.getByRole('tab', { name: /Healthy 1/ }));
  expect(screen.getByText('@acme')).toBeVisible();
  expect(screen.queryByText('@studio')).not.toBeInTheDocument();
});

it('shows one row per channel with its kind and the login it is connected via', () => {
  view();

  const page = screen.getByRole('article', { name: 'Acme Studio' });
  expect(page).toHaveTextContent('Company page');
  expect(page).toHaveTextContent('via Dana Rivera');
  expect(screen.getByRole('article', { name: '@acme' })).toHaveTextContent('via Acme Team');
  expect(screen.getAllByRole('article')).toHaveLength(3);
});

it('disconnects from the row menu only, with no one-click remove button on the row', () => {
  view();

  expect(screen.queryByRole('button', { name: /^Disconnect / })).not.toBeInTheDocument();
});

it('lists networks without channels under Add a network instead of as empty cards', () => {
  view();

  const add = screen.getByRole('region', { name: 'Add a network' });
  expect(within(add).getByRole('region', { name: 'Facebook' })).toBeVisible();
  expect(within(add).getByRole('region', { name: 'Snapchat' })).toHaveTextContent('Coming soon');
  expect(within(add).queryByRole('region', { name: 'LinkedIn' })).not.toBeInTheDocument();
  expect(screen.queryByText('No accounts yet')).not.toBeInTheDocument();
});

it('shows only the networks to add when nothing is connected yet', () => {
  view([]);

  expect(screen.getByRole('region', { name: 'Add a network' })).toBeVisible();
  expect(screen.queryByRole('article')).not.toBeInTheDocument();
});

it('keeps Add a network to the All tab', async () => {
  view();

  await userEvent.click(screen.getByRole('tab', { name: /Healthy 1/ }));
  expect(screen.queryByRole('region', { name: 'Add a network' })).not.toBeInTheDocument();
});

it('removes a channel when disconnected and says how many scheduled posts no longer go to it', async () => {
  del.mockResolvedValue({ success: true, message: 'Channel removed', data: { cancelled_posts: 1 } });
  view();

  await userEvent.click(screen.getByRole('button', { name: 'More actions for @acme' }));
  await userEvent.click(screen.getByRole('menuitem', { name: 'Disconnect' }));
  const dialog = screen.getByRole('dialog', { name: 'Disconnect @acme?' });
  expect(dialog).toHaveTextContent('1 scheduled post will no longer go to @acme.');
  await userEvent.click(within(dialog).getByRole('button', { name: 'Disconnect' }));

  await waitFor(() => expect(del).toHaveBeenCalledWith(`${base}/channels/healthy`));
  expect(post).not.toHaveBeenCalled();
  expect(await screen.findByText('Disconnected @acme')).toBeVisible();
  expect(screen.getByText('1 scheduled post will no longer go to it.')).toBeVisible();
  expect(refresh).toHaveBeenCalled();
  expect(document.body).not.toHaveTextContent(/will fail until/);
});

it('says a channel without scheduled posts can be added again', async () => {
  view([{ ...accounts[0], scheduled: 0 }]);

  await userEvent.click(screen.getByRole('button', { name: 'More actions for @acme' }));
  await userEvent.click(screen.getByRole('menuitem', { name: 'Disconnect' }));

  expect(screen.getByRole('dialog', { name: 'Disconnect @acme?' })).toHaveTextContent('You can add it again at any time.');
});

it('shows scheduled impact and keeps failed disconnect confirmation recoverable', async () => {
  del.mockRejectedValue(new ApiError(500, 'Server error', null, null, null, {}));
  view();

  await userEvent.click(screen.getByRole('button', { name: 'More actions for @studio' }));
  await userEvent.click(screen.getByRole('menuitem', { name: 'Disconnect' }));
  const dialog = screen.getByRole('dialog', { name: 'Disconnect @studio?' });
  expect(dialog).toHaveTextContent('3 scheduled posts will no longer go to @studio.');
  await userEvent.click(within(dialog).getByRole('button', { name: 'Disconnect' }));

  await waitFor(() => expect(del).toHaveBeenCalledWith(`${base}/channels/down`));
  expect(dialog).toHaveAttribute('open');
  expect(screen.getByText("Couldn't disconnect")).toBeVisible();
  expect(screen.getByText('Server error')).toBeVisible();
});

it('hides mutation controls for viewers and announces a connected account once', async () => {
  canPost = false;
  (useSearchParams as jest.Mock).mockReturnValue(new URLSearchParams('connected=tiktok'));
  view();

  expect(
    screen.queryByRole('button', { name: /Connect|Add another|Reconnect|Disconnect/ })
  ).not.toBeInTheDocument();
  expect(await screen.findByText('TikTok connected')).toBeVisible();
  expect(replace).toHaveBeenCalledWith('/dashboard/accounts');
});

it.each([
  ['OAUTH_PROVIDER_DENIED', 'The connection was cancelled'],
  ['OAUTH_STATE_INVALID', 'That connection attempt expired'],
  ['SUBSCRIPTION_REQUIRED', 'Your plan has ended'],
  ['SOMETHING_NEW', 'Connection failed'],
])('explains the OAuth error %s', async (code, title) => {
  (useSearchParams as jest.Mock).mockReturnValue(new URLSearchParams({ error: code }));
  view();

  expect(await screen.findByText(title)).toBeVisible();
  expect(replace).toHaveBeenCalledWith('/dashboard/accounts');
});

it('starts OAuth through the workspace API and comes back to the accounts page', async () => {
  post.mockResolvedValue({ success: true, data: { authorization_url: 'https://provider.test/authorize' } });
  view();

  await userEvent.click(screen.getByRole('button', { name: 'Reconnect' }));
  const dialog = screen.getByRole('dialog', { name: 'Reconnect TikTok' });
  expect(dialog).toHaveTextContent('@studio');
  expect(dialog).toHaveTextContent(/Sign in as\s*S?Studio/);
  expect(dialog).toHaveTextContent('3 scheduled posts publish once it is reconnected.');
  expect(within(dialog).queryByRole('list', { name: 'Progress' })).not.toBeInTheDocument();
  await userEvent.click(within(dialog).getByRole('button', { name: 'Sign in to TikTok' }));

  await waitFor(() =>
    expect(post).toHaveBeenCalledWith(`${base}/social-accounts/oauth/tiktok`, { return_url: '/dashboard/accounts', connection: 'login-tt' })
  );
});

it('refreshes a connection and asks for a reconnect when the token is gone', async () => {
  post
    .mockResolvedValueOnce({ success: true })
    .mockRejectedValueOnce(new ApiError(401, 'The social account authentication has expired.', 'PLATFORM_AUTHENTICATION_EXPIRED', 'authentication_error', null, {}));
  view();

  await userEvent.click(screen.getByRole('button', { name: 'More actions for @acme' }));
  await userEvent.click(screen.getByRole('menuitem', { name: 'Refresh connection' }));
  expect(post).toHaveBeenCalledWith(`${base}/connections/login-x/refresh`);
  expect(await screen.findByText('Refreshed @acme')).toBeVisible();

  await userEvent.click(screen.getByRole('button', { name: 'More actions for @acme' }));
  await userEvent.click(screen.getByRole('menuitem', { name: 'Refresh connection' }));
  expect(await screen.findByText('Reconnect @acme to keep publishing.')).toBeVisible();
});

it.each(['fb', 'ig'] as const)('offers reconnect instead of token refresh for %s through Facebook Login', async (platform) => {
  view([{ ...accounts[0], platform, connection: { id: 'login-fb', name: 'Acme Team', provider: 'facebook_login' } }], [{ platform, connectable: true }]);
  await userEvent.click(screen.getByRole('button', { name: 'More actions for @acme' }));
  expect(screen.queryByRole('menuitem', { name: 'Refresh connection' })).not.toBeInTheDocument();
  expect(screen.getByRole('menuitem', { name: 'Reconnect' })).toBeVisible();
});

it('keeps token refresh available for direct Instagram Login', async () => {
  view([{ ...accounts[0], platform: 'ig', connection: { id: 'login-ig', name: 'Acme Team', provider: 'instagram_login' } }], [{ platform: 'ig', connectable: true }]);
  await userEvent.click(screen.getByRole('button', { name: 'More actions for @acme' }));
  expect(screen.getByRole('menuitem', { name: 'Refresh connection' })).toBeVisible();
});

it('offers only the networks PayToSocial has switched on', () => {
  view(
    accounts.filter((a) => a.platform !== 'x'),
    allPlatforms.filter((p) => p.platform !== 'x')
  );

  expect(screen.queryByRole('region', { name: 'X' })).not.toBeInTheDocument();
  expect(within(screen.getByRole('region', { name: 'LinkedIn' })).getByRole('button', { name: /Connect|Add another/ })).toBeVisible();
  expect(within(screen.getByRole('region', { name: 'Snapchat' })).getByText('Coming soon')).toBeVisible();
});

it('explains a connection refused because the network is switched off', async () => {
  (useSearchParams as jest.Mock).mockReturnValue(new URLSearchParams('error=PLATFORM_DISABLED'));
  view();

  expect(await screen.findByText("That network isn't available")).toBeVisible();
});

it('offers a Facebook login already in the workspace without signing in again, or a different login', async () => {
  post.mockResolvedValue({ success: true, data: { authorization_url: 'https://www.facebook.com/dialog/oauth' } });
  view(accounts, allPlatforms, [
    { id: 'login-fb', name: 'Dana Rivera', provider: 'facebook_login', platforms: ['fb', 'ig'] },
    { id: 'login-x', name: 'Acme Team', provider: 'x', platforms: ['x'] },
  ]);

  await userEvent.click(within(screen.getByRole('region', { name: 'Facebook' })).getByRole('button', { name: 'Connect' }));
  const dialog = screen.getByRole('dialog', { name: 'Connect Facebook' });

  expect(within(dialog).getByRole('link', { name: "Choose more from Dana Rivera's account" })).toHaveAttribute(
    'href',
    '/dashboard/accounts/add?connection=login-fb&platform=facebook'
  );
  expect(within(dialog).getByRole('group', { name: 'Already connected' })).toBeVisible();
  expect(within(dialog).getByRole('group', { name: 'Sign in' })).toBeVisible();
  expect(within(dialog).queryByRole('link', { name: /Acme Team/ })).not.toBeInTheDocument();
  expect(post).not.toHaveBeenCalled();

  expect(within(dialog).queryByRole('button', { name: 'Sign in to Facebook' })).not.toBeInTheDocument();
  await userEvent.click(within(dialog).getByRole('button', { name: 'Another Facebook account' }));
  await waitFor(() =>
    expect(post).toHaveBeenCalledWith(`${base}/social-accounts/oauth/facebook`, { return_url: '/dashboard/accounts' })
  );
});

it('goes straight to OAuth when no login for that network is in the workspace', async () => {
  view(accounts, allPlatforms, [{ id: 'login-x', name: 'Acme Team', provider: 'x', platforms: ['x'] }]);

  await userEvent.click(within(screen.getByRole('region', { name: 'Facebook' })).getByRole('button', { name: 'Connect' }));
  const dialog = screen.getByRole('dialog', { name: 'Connect Facebook' });

  expect(within(dialog).queryByRole('link')).not.toBeInTheDocument();
  expect(dialog).toHaveTextContent('then choose the Pages to add');
  const grant = within(dialog).getByRole('region', { name: 'PayToSocial will be able to' });
  expect(grant).toHaveTextContent('Publish to the Pages you add');
  expect(grant).toHaveTextContent('Never sees your password');
  expect(within(dialog).getByRole('button', { name: 'Sign in to Facebook' })).toBeVisible();
});

const withInstagram: ConnectablePlatform[] = [...allPlatforms, { platform: 'ig', connectable: true }];
const instagramLogins: LoginOption[] = [
  { id: 'login-fb', name: 'Dana Rivera', provider: 'facebook_login', platforms: ['fb', 'ig'] },
  { id: 'login-ig', name: 'studio', provider: 'instagram_login', platforms: ['ig'] },
];

it('connects Instagram through Facebook, offering only Facebook logins to reuse', async () => {
  post.mockResolvedValue({ success: true, data: { authorization_url: 'https://www.facebook.com/dialog/oauth' } });
  view(accounts, withInstagram, instagramLogins);

  await userEvent.click(within(screen.getByRole('region', { name: 'Instagram' })).getByRole('button', { name: 'Connect' }));
  const dialog = screen.getByRole('dialog', { name: 'Connect Instagram' });

  expect(within(dialog).getByRole('link', { name: "Choose more from Dana Rivera's account" })).toHaveAttribute(
    'href',
    '/dashboard/accounts/add?connection=login-fb&platform=instagram'
  );
  expect(within(dialog).queryByRole('link', { name: /studio/ })).not.toBeInTheDocument();
  expect(dialog).toHaveTextContent('or sign in with another');
  const routes = within(dialog).getByRole('group', { name: 'Sign in' });
  expect(within(routes).getByRole('button', { name: /Continue with Instagram/ })).toBeVisible();

  await userEvent.click(within(dialog).getByRole('button', { name: /Continue with Facebook/ }));
  await waitFor(() =>
    expect(post).toHaveBeenCalledWith(`${base}/social-accounts/oauth/instagram`, { return_url: '/dashboard/accounts' })
  );
});

it('connects one professional Instagram account through Instagram Login', async () => {
  post.mockResolvedValue({ success: true, data: { authorization_url: 'https://www.instagram.com/oauth/authorize' } });
  view(accounts, withInstagram);

  await userEvent.click(within(screen.getByRole('region', { name: 'Instagram' })).getByRole('button', { name: 'Connect' }));
  await userEvent.click(within(screen.getByRole('dialog', { name: 'Connect Instagram' })).getByRole('button', { name: /Continue with Instagram/ }));

  await waitFor(() =>
    expect(post).toHaveBeenCalledWith(`${base}/social-accounts/oauth/instagram`, { return_url: '/dashboard/accounts', route: 'instagram_login' })
  );
});

it('shows how an Instagram channel is connected and reconnects it the same way', async () => {
  post.mockResolvedValue({ success: true, data: { authorization_url: 'https://www.instagram.com/oauth/authorize' } });
  const instagram: AccountDto[] = [
    { ...accounts[0], id: 'ig-login', platform: 'ig', handle: '@studio', name: 'Studio', kind: 'Business account', connection: { id: 'login-ig', name: 'studio', provider: 'instagram_login' } },
    { ...accounts[0], id: 'ig-facebook', platform: 'ig', handle: '@bakery', name: 'Bakery', kind: 'Business account', connection: { id: 'login-fb', name: 'Dana Rivera', provider: 'facebook_login' } },
  ];
  const first = view(instagram, withInstagram, instagramLogins);

  expect(screen.getByRole('article', { name: '@studio' })).toHaveTextContent('via studio · Instagram login');
  expect(screen.getByRole('article', { name: '@bakery' })).toHaveTextContent('via Dana Rivera · Facebook login');

  await userEvent.click(screen.getByRole('button', { name: 'More actions for @studio' }));
  await userEvent.click(screen.getByRole('menuitem', { name: 'Reconnect' }));
  await userEvent.click(within(screen.getByRole('dialog', { name: 'Reconnect Instagram' })).getByRole('button', { name: 'Sign in to Instagram' }));
  await waitFor(() =>
    expect(post).toHaveBeenLastCalledWith(`${base}/social-accounts/oauth/instagram`, { return_url: '/dashboard/accounts', route: 'instagram_login', connection: 'login-ig' })
  );

  // The browser has left for Instagram; start again on a fresh page.
  first.unmount();
  view(instagram, withInstagram, instagramLogins);
  await userEvent.click(screen.getByRole('button', { name: 'More actions for @bakery' }));
  await userEvent.click(screen.getByRole('menuitem', { name: 'Reconnect' }));
  await userEvent.click(within(screen.getByRole('dialog', { name: 'Reconnect Instagram' })).getByRole('button', { name: 'Sign in to Instagram' }));
  await waitFor(() =>
    expect(post).toHaveBeenLastCalledWith(`${base}/social-accounts/oauth/instagram`, { return_url: '/dashboard/accounts', connection: 'login-fb' })
  );
});

const linkedInLogin: LoginOption = {
  id: 'login-li',
  name: 'Dana Rivera',
  provider: 'linkedin',
  platforms: ['li'],
  channels: [
    { id: 'warning', platform: 'li', kind: 'Company page', name: 'Acme Studio', handle: null, scheduled: 2 },
    { id: 'hidden', platform: 'li', kind: 'Profile', name: 'Dana Rivera profile', handle: null, scheduled: 1 },
  ],
};

it('removes a login with every channel it reaches, after listing them', async () => {
  del.mockResolvedValue({ success: true, data: { removed_channels: 2, cancelled_posts: 3 } });
  view(accounts, allPlatforms, [linkedInLogin]);

  await userEvent.click(screen.getByRole('button', { name: 'More actions for Acme Studio' }));
  await userEvent.click(screen.getByRole('menuitem', { name: 'Remove login…' }));
  const dialog = screen.getByRole('dialog', { name: "Remove Dana Rivera's login?" });

  const listed = within(dialog).getAllByRole('listitem');
  expect(listed).toHaveLength(2);
  expect(listed[0]).toHaveTextContent('Acme Studio');
  expect(listed[0]).toHaveTextContent('LinkedIn');
  expect(listed[0]).toHaveTextContent('Company page');
  expect(listed[1]).toHaveTextContent('Dana Rivera profile');
  // A long name truncates instead of widening the dialog (the name shrinks, the platform and kind do not).
  expect(within(listed[0]).getByText('Acme Studio')).toHaveClass('loginChannelName');
  expect(within(listed[0]).getByText('LinkedIn · Company page')).toHaveClass('loginChannelKind');
  expect(dialog).toHaveTextContent('3 scheduled posts will no longer go to them.');
  expect(dialog).toHaveTextContent('The login and all of these channels are removed.');

  await userEvent.click(within(dialog).getByRole('button', { name: 'Remove login' }));

  await waitFor(() => expect(del).toHaveBeenCalledWith(`${base}/connections/login-li`));
  expect(await screen.findByText("Removed Dana Rivera's login")).toBeVisible();
  expect(screen.getByText('2 channels removed. 3 scheduled posts will no longer go to them.')).toBeVisible();
  expect(refresh).toHaveBeenCalled();
});

it('offers to remove the login only on channels reached through one', async () => {
  view([{ ...accounts[0], connection: null }]);

  await userEvent.click(screen.getByRole('button', { name: 'More actions for @acme' }));

  expect(screen.queryByRole('menuitem', { name: /Remove login/ })).not.toBeInTheDocument();
});

it('keeps the login removal open when it fails', async () => {
  del.mockRejectedValue(new ApiError(500, 'Server error', null, null, null, {}));
  view(accounts, allPlatforms, [linkedInLogin]);

  await userEvent.click(screen.getByRole('button', { name: 'More actions for Acme Studio' }));
  await userEvent.click(screen.getByRole('menuitem', { name: 'Remove login…' }));
  const dialog = screen.getByRole('dialog', { name: "Remove Dana Rivera's login?" });
  await userEvent.click(within(dialog).getByRole('button', { name: 'Remove login' }));

  expect(await screen.findByText("Couldn't remove the login")).toBeVisible();
  expect(screen.getByText('Server error')).toBeVisible();
  expect(dialog).toHaveAttribute('open');
  expect(refresh).not.toHaveBeenCalled();
});

it('says the login being reconnected still needs reconnecting when someone else signed in', async () => {
  (useSearchParams as jest.Mock).mockReturnValue(new URLSearchParams('reconnect=different_account&login=login-li'));
  view(accounts, allPlatforms, [linkedInLogin]);

  expect(await screen.findByText('You signed in with a different account')).toBeVisible();
  expect(screen.getByText(/Dana Rivera's login still needs reconnecting/)).toBeVisible();
  expect(replace).toHaveBeenCalledWith('/dashboard/accounts');
});

it('says a network without a pick step adds the account straight away', async () => {
  view();

  await userEvent.click(within(screen.getByRole('region', { name: 'Facebook' })).getByRole('button', { name: 'Connect' }));
  await userEvent.keyboard('{Escape}');
  await userEvent.click(within(screen.getByRole('region', { name: 'X' })).getByRole('button', { name: 'Add another' }));

  const dialog = screen.getByRole('dialog', { name: 'Connect X' });
  expect(dialog).toHaveTextContent('added as soon as you are back');
  expect(within(dialog).getByRole('region', { name: 'PayToSocial will be able to' })).toHaveTextContent('Post and upload media as you');
});

it('tells a lost-access reconnect to get access back on the network first', async () => {
  view([{ ...accounts[0], id: 'lost', handle: '@lost', health: 'down', issue: 'lost_access' }]);

  await userEvent.click(screen.getByRole('button', { name: 'Reconnect' }));

  expect(screen.getByRole('dialog', { name: 'Reconnect X' })).toHaveTextContent('ask one of its admins to give you access first');
});

it('shows which account is opening on the card that was chosen', async () => {
  post.mockReturnValue(new Promise(() => {}));
  view(accounts, withInstagram, instagramLogins);

  await userEvent.click(within(screen.getByRole('region', { name: 'Instagram' })).getByRole('button', { name: 'Connect' }));
  await userEvent.click(within(screen.getByRole('dialog', { name: 'Connect Instagram' })).getByRole('button', { name: /Continue with Instagram/ }));

  const routes = screen.getByRole('group', { name: 'Sign in' });
  expect(within(routes).getByRole('button', { name: /Continue with Instagram/ })).toHaveTextContent('Opening Instagram…');
  expect(within(routes).getByRole('button', { name: /Continue with Facebook/ })).toBeDisabled();
});

it('reads lost access and needs reconnecting on the health line, with a Reconnect button for both', () => {
  view([
    { ...accounts[0], id: 'lost', handle: '@lost', health: 'down', issue: 'lost_access' },
    { ...accounts[0], id: 'login', handle: '@login', health: 'warn', tokenDaysLeft: 40, issue: 'needs_reconnect' },
  ]);

  const lost = screen.getByRole('article', { name: '@lost' });
  const login = screen.getByRole('article', { name: '@login' });
  expect(lost).toHaveTextContent('Lost access');
  expect(login).toHaveTextContent('Needs reconnecting');
  expect(login).not.toHaveTextContent('Token expires');
  expect(within(lost).getByRole('button', { name: 'Reconnect' })).toBeVisible();
  expect(within(login).getByRole('button', { name: 'Reconnect' })).toBeVisible();
});
