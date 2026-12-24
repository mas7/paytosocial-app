'use client';

import { useEffect, useState } from 'react';

import Link from 'next/link';
import { useRouter, useSearchParams } from 'next/navigation';

import { Avatar, Badge, Button, EmptyState, Menu, Modal, PlatformIcon, Tabs, useToast } from '@/components/ds';
import { PLATFORM_NAMES, type PlatformKey } from '@/components/sections/hero-plan/platforms';
import { apiBrowser } from '@/lib/api/browser';
import { ApiError } from '@/lib/api/errors';
import { SOCIAL_PLATFORM, platformKey } from '@/lib/platform-key';

import { useDashboard } from '../DashboardContext';
import styles from './accounts.module.css';

export type AccountHealth = 'ok' | 'warn' | 'down';

/** One channel card: a Page, Company page, profile or YouTube channel. */
export interface AccountDto {
  id: string;
  platform: PlatformKey;
  handle: string;
  name: string;
  /** "Page", "Company page", "Profile"… */
  kind: string;
  avatarUrl: string | null;
  health: AccountHealth;
  tokenDaysLeft: number | null;
  lastUsed: string | null;
  /** "used 3d ago" / "never used", computed server-side. */
  used: string;
  /** Scheduled posts that publish through this channel. */
  scheduled: number;
  /** Why it cannot publish until someone acts: PayToSocial lost access to it, or it or its login must be reconnected. */
  issue?: 'lost_access' | 'needs_reconnect' | null;
  /** The login the channel is reached through ("connected via …"); its token is refreshed there. `provider` is its route, e.g. instagram_login. */
  connection: { id: string; name: string; provider: string } | null;
}

/** A channel a login reaches, as the login removal confirmation lists it. */
export interface LoginChannel {
  id: string;
  platform: PlatformKey;
  /** "Page", "Company page", "Profile"… */
  kind: string;
  name: string;
  handle: string | null;
  scheduled: number;
}

/** A login in the workspace that can add channels on these networks without signing in again. */
export interface LoginOption {
  id: string;
  name: string;
  avatarUrl?: string | null;
  /** The login route: facebook_login, instagram_login, linkedin… */
  provider: string;
  platforms: PlatformKey[];
  /** Every channel the login reaches (not removed), including ones on networks this page does not show. */
  channels?: LoginChannel[];
}

/** The login a removal confirmation is for, and the channels it takes with it. */
interface LoginRemoval {
  id: string;
  name: string;
  channels: LoginChannel[];
}

/** Instagram connects through Facebook Login (accounts linked to a Page) or Instagram Login (one professional account). */
type InstagramRoute = 'facebook_login' | 'instagram_login';

const INSTAGRAM_ROUTES: { route: InstagramRoute; label: string; sub: string }[] = [
  { route: 'facebook_login', label: 'Continue with Facebook', sub: 'Business accounts linked to your Facebook Pages. You choose which to add.' },
  { route: 'instagram_login', label: 'Continue with Instagram', sub: 'One Business or Creator account, signed in directly. No Facebook Page needed.' },
];

const ROUTE_LABEL: Record<string, string> = { facebook_login: 'Facebook login', instagram_login: 'Instagram login' };

type Tab = 'all' | 'attention' | 'healthy';

/** What a channel on each network is, as the network names it. */
const NOTE: Record<PlatformKey, string> = {
  x: 'Profiles',
  li: 'Profiles and company pages',
  fb: 'Pages',
  ig: 'Business and Creator accounts',
  th: 'Profiles',
  yt: 'Channels',
  pi: 'Profiles, pinning to your boards',
  tt: 'Creator accounts',
  sc: 'Public Profiles',
};

/** Networks where step 2 of connecting is picking Pages or accounts rather than one profile. */
const PAGE_PICKER = new Set<PlatformKey>(['fb', 'ig', 'li']);

/** What the pick screen offers after signing in, on networks that have one. */
const PICK_WHAT: Partial<Record<PlatformKey, string>> = {
  fb: 'the Pages to add',
  li: 'your profile and company pages to add',
  ig: 'the Instagram accounts to add',
};

/** What a login on a picker network adds, for "3 Pages added". */
const PICK_NOUN: Partial<Record<PlatformKey, [string, string]>> = {
  fb: ['Page', 'Pages'],
  li: ['page', 'pages'],
  ig: ['account', 'accounts'],
};

/** Why a channel needs reconnecting, as the dialog opens with it. */
function reconnectReason(a: AccountDto) {
  if (a.issue === 'lost_access') return `PayToSocial can no longer publish to this ${a.kind.toLowerCase()}.`;
  if (a.issue === 'needs_reconnect') return 'Its sign-in has expired.';
  return 'Sign in again to keep it publishing.';
}

/** The pick screen for a login and the network it adds channels on. */
const pickPath = (loginId: string, platform: PlatformKey) =>
  `/dashboard/accounts/add?${new URLSearchParams({ connection: loginId, platform: SOCIAL_PLATFORM[platform] })}`;

/** A network PayToSocial offers (`GET …/social-accounts/platforms`); switched-off networks are left out. */
export interface ConnectablePlatform {
  platform: PlatformKey;
  /** False while PayToSocial has not built the connection yet (shown as "Coming soon"). */
  connectable: boolean;
}

/**
 * What signing in lets PayToSocial do, in plain words, from the permissions each integration requests
 * (backend/app/Modules/SocialAccounts/Integrations/*: SCOPES). Keep in step with them.
 */
const GRANTS: Record<PlatformKey, string[]> = {
  fb: ['Publish to the Pages you add', 'See the Pages you manage', 'Read your name and profile picture'],
  ig: ['Publish to the Instagram accounts you add', 'See their names, pictures and posts'],
  li: ['Post as you', 'See the company pages you administer', 'Read your name, photo and email'],
  x: ['Post and upload media as you', 'Read your profile and posts', 'Stay connected without signing in again'],
  pi: ['Create Pins and boards', 'See your profile, boards and Pins'],
  yt: ['Upload videos to your channel', 'Read your name and email'],
  th: ['Publish threads as you', 'Read your profile'],
  tt: ['Publish videos to your account', 'Read your profile'],
  sc: ['Publish to your Public Profile', 'Read your profile'],
};

/** What a network can and cannot connect, shown before signing in. */
const OAUTH_NOTE: Partial<Record<PlatformKey, string>> = {
  ig: 'Only Business and Creator accounts can be connected, not personal ones.',
  sc: 'Only Public Profiles can be connected, not personal accounts.',
};

/** The OAuth callback returns here with `?connected=<platform>` or `?error=<CODE>` (Laravel error codes). */
const CALLBACK_ERRORS: Record<string, { title: string; description: string }> = {
  OAUTH_PROVIDER_DENIED: { title: 'The connection was cancelled', description: 'Nothing was connected. Try again when you are ready.' },
  OAUTH_STATE_INVALID: { title: 'That connection attempt expired', description: 'Start the connection again from this page.' },
  SUBSCRIPTION_REQUIRED: { title: 'Your plan has ended', description: 'Subscribe to connect accounts and keep publishing.' },
  INVALID_PLATFORM_PAYLOAD: { title: "Couldn't read that account", description: 'The network sent an incomplete profile. Please try again.' },
  PLATFORM_DISABLED: { title: "That network isn't available", description: "It's switched off on PayToSocial right now." },
};
const CALLBACK_FALLBACK = { title: 'Connection failed', description: 'Please try again.' };

const plural = (count: number, word: string) => `${count} ${word}${count === 1 ? '' : 's'}`;

/** "1 scheduled post will" / "3 scheduled posts will". */
const scheduledWill = (count: number) => `${plural(count, 'scheduled post')} will`;

/** The API's message for a failed request, or a retry hint when the network failed. */
const failureDescription = (e: unknown) => (e instanceof ApiError && e.status !== 0 ? e.message : 'Please try again.');

function initials(handle: string, name: string) {
  const src = name || handle.replace(/^@/, '');
  return src
    .split(/[\s._-]+/)
    .filter(Boolean)
    .slice(0, 2)
    .map((w) => w[0])
    .join('')
    .toUpperCase();
}

function healthLabel(a: AccountDto) {
  if (a.issue === 'lost_access') return 'Lost access';
  if (a.issue === 'needs_reconnect') return 'Needs reconnecting';
  if (a.health === 'down') return 'Disconnected';
  if (a.health === 'warn') {
    const d = a.tokenDaysLeft ?? 0;
    return d <= 0 ? 'Token expired' : `Token expires in ${d} day${d === 1 ? '' : 's'}`;
  }
  return 'Healthy';
}

export default function AccountsClient({
  accounts,
  logins = [],
  workspaceId,
  platforms,
}: {
  accounts: AccountDto[];
  logins?: LoginOption[];
  workspaceId: string;
  platforms: ConnectablePlatform[];
}) {
  const { canPost } = useDashboard();
  const toast = useToast();
  const router = useRouter();
  const searchParams = useSearchParams();

  const [tab, setTab] = useState<Tab>('all');
  const [oauth, setOauth] = useState<{ platform: PlatformKey; reconnect?: AccountDto } | null>(null);
  const [connecting, setConnecting] = useState(false);
  /** Which choice card opened the network, so it can say so while the browser leaves. */
  const [opening, setOpening] = useState<string | null>(null);
  const [disconnect, setDisconnect] = useState<AccountDto | null>(null);
  const [disconnecting, setDisconnecting] = useState(false);
  const [refreshing, setRefreshing] = useState<string | null>(null);
  const [removeLogin, setRemoveLogin] = useState<LoginRemoval | null>(null);
  const [removingLogin, setRemovingLogin] = useState(false);
  const base = `/api/v1/workspaces/${workspaceId}`;

  // OAuth callback outcome → toast, then drop the query so a refresh does not repeat it.
  useEffect(() => {
    const connected = searchParams.get('connected');
    const code = searchParams.get('error');
    const differentAccount = searchParams.get('reconnect') === 'different_account';
    if (!connected && !code && !differentAccount) return;
    if (differentAccount) {
      // A Reconnect where someone else signed in: their login was saved, the one being fixed was not touched.
      const original = logins.find((l) => l.id === searchParams.get('login'));
      toast({
        title: 'You signed in with a different account',
        description: `${original ? `${original.name}'s login` : 'The login you were reconnecting'} still needs reconnecting. Sign in as that account to fix it.`,
        tone: 'error',
      });
    } else if (connected) toast({ title: `${PLATFORM_NAMES[platformKey(connected)]} connected`, tone: 'success' });
    else toast({ ...(CALLBACK_ERRORS[code!] ?? CALLBACK_FALLBACK), tone: 'error' });
    router.replace('/dashboard/accounts');
  }, [searchParams, toast, router, logins]);

  const attention = accounts.filter((a) => a.health !== 'ok');
  const visible = tab === 'all' ? accounts : tab === 'attention' ? attention : accounts.filter((a) => a.health === 'ok');
  const offered = platforms.map((p) => p.platform);
  const comingSoon = new Set(platforms.filter((p) => !p.connectable).map((p) => p.platform));
  // Networks with channels get a card; the rest are offered once, below, on the All tab.
  const cards = offered.filter((k) => visible.some((a) => a.platform === k));
  const toAdd = tab === 'all' ? offered.filter((k) => !accounts.some((a) => a.platform === k)) : [];

  /**
   * Starts OAuth; Instagram Login goes by its own route, everything else by the network's default login.
   * A Reconnect names the login it is for, so Laravel can tell whether the same person signed in.
   */
  const startConnect = async (platform: PlatformKey, route?: InstagramRoute, connectionId?: string, choice?: string) => {
    setConnecting(true);
    setOpening(choice ?? null);
    try {
      const { data } = await apiBrowser.post<{ data: { authorization_url: string } }>(`${base}/social-accounts/oauth/${SOCIAL_PLATFORM[platform]}`, {
        return_url: '/dashboard/accounts',
        ...(route === 'instagram_login' ? { route } : {}),
        ...(connectionId ? { connection: connectionId } : {}),
      });
      window.location.href = data.authorization_url;
      return;
    } catch (e) {
      const description = e instanceof ApiError && e.status !== 0 ? e.message : 'Please try again.';
      toast({ title: "Couldn't start the connection", description, tone: 'error' });
    }
    setConnecting(false);
    setOpening(null);
    setOauth(null);
  };

  const confirmDisconnect = async () => {
    if (!disconnect) return;
    setDisconnecting(true);
    const removed = await apiBrowser.delete<{ data?: { cancelled_posts: number } }>(`${base}/channels/${disconnect.id}`).then(
      (res) => ({ cancelled: res?.data?.cancelled_posts ?? 0 }),
      (e: unknown) => ({ error: failureDescription(e) })
    );
    setDisconnecting(false);
    if (!('error' in removed)) {
      toast({
        title: `Disconnected ${disconnect.handle}`,
        description: removed.cancelled ? `${scheduledWill(removed.cancelled)} no longer go to it.` : 'No scheduled posts were going to it.',
        tone: 'success',
      });
      setDisconnect(null);
      router.refresh();
    } else {
      toast({ title: "Couldn't disconnect", description: removed.error, tone: 'error' });
    }
  };

  /** Opens the login removal confirmation, listing every channel the login reaches (falling back to this one). */
  const askRemoveLogin = (a: AccountDto) => {
    if (!a.connection) return;
    const login = logins.find((l) => l.id === a.connection!.id);
    const fallback: LoginChannel = { id: a.id, platform: a.platform, kind: a.kind, name: a.name || a.handle, handle: a.handle, scheduled: a.scheduled };
    setRemoveLogin({ id: a.connection.id, name: a.connection.name, channels: login?.channels?.length ? login.channels : [fallback] });
  };

  const confirmRemoveLogin = async () => {
    if (!removeLogin) return;
    setRemovingLogin(true);
    const removed = await apiBrowser
      .delete<{ data?: { removed_channels: number; cancelled_posts: number } }>(`${base}/connections/${removeLogin.id}`)
      .then(
        (res) => ({ channels: res?.data?.removed_channels ?? 0, cancelled: res?.data?.cancelled_posts ?? 0 }),
        (e: unknown) => ({ error: failureDescription(e) })
      );
    setRemovingLogin(false);
    if (!('error' in removed)) {
      toast({
        title: `Removed ${removeLogin.name}'s login`,
        description: `${plural(removed.channels, 'channel')} removed. ${
          removed.cancelled ? `${scheduledWill(removed.cancelled)} no longer go to them.` : 'No scheduled posts were going to them.'
        }`,
        tone: 'success',
      });
      setRemoveLogin(null);
      router.refresh();
    } else {
      toast({ title: "Couldn't remove the login", description: removed.error, tone: 'error' });
    }
  };

  /** Renews the channel's login token now instead of waiting for the scheduled refresh. */
  const refreshConnection = async (a: AccountDto) => {
    if (!a.connection) return;
    setRefreshing(a.id);
    try {
      await apiBrowser.post(`${base}/connections/${a.connection.id}/refresh`);
      toast({ title: `Refreshed ${a.handle}`, description: 'The connection is good for publishing.', tone: 'success' });
      router.refresh();
    } catch (e) {
      if (e instanceof ApiError && e.status === 401) {
        toast({ title: 'Token expired', description: `Reconnect ${a.handle} to keep publishing.`, tone: 'error' });
      } else {
        const description = e instanceof ApiError && e.status !== 0 ? e.message : 'Please try again.';
        toast({ title: "Couldn't refresh", description, tone: 'error' });
      }
    } finally {
      setRefreshing(null);
    }
  };

  const oauthName = oauth ? PLATFORM_NAMES[oauth.platform] : '';
  // "Add another" on a network that picks Pages can reuse a login already in the workspace. Instagram's pick
  // screen lists the accounts behind Facebook Pages, so only Facebook logins are offered for it.
  const reusable =
    oauth && !oauth.reconnect && PAGE_PICKER.has(oauth.platform)
      ? logins.filter((l) => l.platforms.includes(oauth.platform) && (oauth.platform !== 'ig' || l.provider === 'facebook_login'))
      : [];
  // A new Instagram connection chooses its login route; a reconnect goes back through the route it came from.
  const choosesRoute = oauth?.platform === 'ig' && !oauth.reconnect;
  const reconnectRoute = oauth?.reconnect?.connection?.provider === 'instagram_login' ? 'instagram_login' : undefined;
  // With choices on screen, each choice is the action; otherwise one Sign in button.
  const hasChoices = reusable.length > 0 || choosesRoute;
  const reconnecting = oauth?.reconnect;
  const oauthDescription = !oauth
    ? ''
    : reconnecting
      ? reconnectReason(reconnecting)
      : reusable.length
        ? 'Choose more from an account that is already connected, or sign in with another.'
        : choosesRoute
          ? 'Choose how to sign in. Either way you approve PayToSocial and come straight back here.'
          : PICK_WHAT[oauth.platform]
            ? `Sign in on ${oauthName} and approve PayToSocial, then choose ${PICK_WHAT[oauth.platform]}.`
            : `Sign in on ${oauthName} and approve PayToSocial. Your account is added as soon as you are back.`;
  const pickedCount = (l: LoginOption) => l.channels?.filter((c) => oauth && c.platform === oauth.platform).length ?? 0;
  const arrow = (
    <svg className={styles.choiceArrow} width="14" height="14" viewBox="0 0 16 16" fill="none" stroke="currentColor" strokeWidth="1.6" aria-hidden="true">
      <path d="M5 11l6-6M6 5h5v5" />
    </svg>
  );
  const chevron = (
    <svg className={styles.choiceArrow} width="14" height="14" viewBox="0 0 16 16" fill="none" stroke="currentColor" strokeWidth="1.6" aria-hidden="true">
      <path d="M6 4l4 4-4 4" />
    </svg>
  );
  const removeLoginScheduled = removeLogin?.channels.reduce((sum, c) => sum + c.scheduled, 0) ?? 0;

  return (
    <>
      <Tabs<Tab>
        aria-label="Account health"
        value={tab}
        onChange={setTab}
        items={[
          { value: 'all', label: 'All', count: accounts.length },
          { value: 'attention', label: 'Needs attention', count: attention.length },
          { value: 'healthy', label: 'Healthy', count: accounts.length - attention.length },
        ]}
      />

      {cards.length === 0 && toAdd.length === 0 && (
        <EmptyState
          title={tab === 'attention' ? 'All accounts are healthy' : 'No healthy accounts'}
          description={tab === 'attention' ? 'Nothing needs you right now.' : 'Reconnect an account to get publishing again.'}
        />
      )}

      {cards.length > 0 && (
        <div className={styles.grid}>
          {cards.map((k) => {
            const list = visible.filter((a) => a.platform === k);
            return (
              <section key={k} className={styles.card} aria-label={PLATFORM_NAMES[k]}>
                <header className={styles.head}>
                  <PlatformIcon platform={k} size={32} />
                  <div className={styles.headText}>
                    <div className={styles.name}>{PLATFORM_NAMES[k]}</div>
                    <div className={styles.note}>{NOTE[k]}</div>
                  </div>
                  {canPost && !comingSoon.has(k) && (
                    <Button variant="secondary" size="sm" onClick={() => setOauth({ platform: k })}>
                      Add another
                    </Button>
                  )}
                </header>

                {list.map((a) => (
                  <article
                    key={a.id}
                    aria-label={a.handle}
                    className={`${styles.row} ${a.health === 'down' || a.issue ? styles.rowDown : a.health === 'warn' ? styles.rowWarn : ''}`}
                  >
                    <Avatar size={28} initials={initials(a.handle, a.name)} src={a.avatarUrl ?? undefined} name={a.name || a.handle} />
                    <div className={styles.rowText}>
                      <div className={styles.title}>
                        <span className={styles.handle}>{a.handle}</span>
                        <span className={styles.kind}>{a.kind}</span>
                      </div>
                      <div className={`${styles.status} ${styles[a.issue ? 'down' : a.health]}`}>
                        <span className={styles.dot} aria-hidden="true" />
                        <span
                          className={styles.statusText}
                          title={`${healthLabel(a)} · ${a.used}${a.connection ? ` · via ${a.connection.name}` : ''}`}
                        >
                          {healthLabel(a)} · {a.used}
                          {a.connection && (
                            <>
                              {' · via '}
                              {a.connection.name}
                              {k === 'ig' && ROUTE_LABEL[a.connection.provider] ? ` · ${ROUTE_LABEL[a.connection.provider]}` : ''}
                            </>
                          )}
                        </span>
                      </div>
                    </div>
                    {canPost && (
                      <>
                        {(a.health === 'down' || a.issue) && (
                          <Button size="sm" className={styles.reconnect} onClick={() => setOauth({ platform: k, reconnect: a })}>
                            Reconnect
                          </Button>
                        )}
                        <Menu
                          items={[
                            ...(a.connection && a.connection.provider !== 'facebook_login'
                              ? [
                                  {
                                    label: refreshing === a.id ? 'Refreshing…' : 'Refresh connection',
                                    onSelect: () => void refreshConnection(a),
                                  },
                                ]
                              : []),
                            { label: 'Reconnect', onSelect: () => setOauth({ platform: k, reconnect: a }) },
                            'separator',
                            { label: 'Disconnect', destructive: true, onSelect: () => setDisconnect(a) },
                            ...(a.connection ? [{ label: 'Remove login…', destructive: true, onSelect: () => askRemoveLogin(a) }] : []),
                          ]}
                          trigger={
                            <button type="button" className={styles.iconBtn} aria-label={`More actions for ${a.handle}`}>
                              <svg width="14" height="14" viewBox="0 0 16 16" fill="currentColor" aria-hidden="true">
                                <circle cx="3" cy="8" r="1.4" />
                                <circle cx="8" cy="8" r="1.4" />
                                <circle cx="13" cy="8" r="1.4" />
                              </svg>
                            </button>
                          }
                        />
                      </>
                    )}
                  </article>
                ))}
              </section>
            );
          })}
        </div>
      )}

      {toAdd.length > 0 && (
        <section className={styles.addSection} aria-labelledby="add-network-title">
          <h2 id="add-network-title" className={styles.addTitle}>
            Add a network
          </h2>
          <div className={styles.addGrid}>
            {toAdd.map((k) => (
              <section key={k} className={styles.addTile} aria-label={PLATFORM_NAMES[k]}>
                <PlatformIcon platform={k} size={32} />
                <div className={styles.headText}>
                  <div className={styles.name}>{PLATFORM_NAMES[k]}</div>
                  <div className={styles.note}>{NOTE[k]}</div>
                </div>
                {comingSoon.has(k) ? (
                  <Badge outline>Coming soon</Badge>
                ) : (
                  canPost && (
                    <Button variant="secondary" size="sm" onClick={() => setOauth({ platform: k })}>
                      Connect
                    </Button>
                  )
                )}
              </section>
            ))}
          </div>
        </section>
      )}

      <Modal
        open={!!oauth}
        onClose={() => !connecting && setOauth(null)}
        title={
          <span className={styles.oauthTitle}>
            {oauth && (
              <span aria-hidden="true">
                <PlatformIcon platform={oauth.platform} size={24} />
              </span>
            )}
            {reconnecting ? `Reconnect ${oauthName}` : `Connect ${oauthName}`}
          </span>
        }
        description={oauthDescription}
        footer={
          <>
            <Button variant="secondary" onClick={() => setOauth(null)} disabled={connecting}>
              Cancel
            </Button>
            {!hasChoices && (
              <Button loading={connecting} onClick={() => oauth && startConnect(oauth.platform, reconnectRoute, oauth.reconnect?.connection?.id)}>
                Sign in to {oauthName}
              </Button>
            )}
          </>
        }
      >
        {oauth && (
          <div className={styles.oauth}>
            {reconnecting && (
              <>
                <div className={styles.reconnectChannel}>
                  <Avatar size={28} initials={initials(reconnecting.handle, reconnecting.name)} src={reconnecting.avatarUrl ?? undefined} name={reconnecting.name || reconnecting.handle} />
                  <div className={styles.rowText}>
                    <div className={styles.title}>
                      <span className={styles.handle}>{reconnecting.handle}</span>
                      <span className={styles.kind}>{reconnecting.kind}</span>
                    </div>
                    <div className={`${styles.status} ${styles[reconnecting.issue ? 'down' : reconnecting.health]}`}>
                      <span className={styles.dot} aria-hidden="true" />
                      <span className={styles.statusText}>{healthLabel(reconnecting)}</span>
                    </div>
                  </div>
                </div>
                {reconnecting.connection && (
                  <div className={styles.signInAs}>
                    <span className={styles.signInAsLabel}>Sign in as</span>{' '}
                    <span className={styles.signInAsWho}>
                      <span aria-hidden="true">
                        <Avatar size={24} initials={initials(reconnecting.connection.name, reconnecting.connection.name)} name={reconnecting.connection.name} />
                      </span>
                      {reconnecting.connection.name}
                    </span>
                    <p className={styles.signInAsNote}>The account it is connected through. Signing in as someone else adds a separate login.</p>
                  </div>
                )}
              </>
            )}

            {reusable.length > 0 && (
              <div className={styles.choiceGroup} role="group" aria-label="Already connected">
                <span className={styles.choiceGroupLabel} aria-hidden="true">
                  Already connected
                </span>
                {reusable.map((l) => {
                  const count = pickedCount(l);
                  const [one, many] = PICK_NOUN[oauth.platform] ?? ['channel', 'channels'];
                  return (
                    <Link
                      key={l.id}
                      className={styles.choice}
                      href={pickPath(l.id, oauth.platform)}
                      aria-label={`Choose more from ${l.name}'s account`}
                    >
                      <Avatar size={28} initials={initials(l.name, l.name)} src={l.avatarUrl ?? undefined} name={l.name} />
                      <span className={styles.choiceText}>
                        <span className={styles.choiceLabel}>{l.name}</span>
                        <span className={styles.choiceSub}>
                          {count > 0 && (
                            <>
                              <span className="ds-mono-num">{count}</span> {count === 1 ? one : many} added ·{' '}
                            </>
                          )}
                          Choose more, no sign-in needed
                        </span>
                      </span>
                      {chevron}
                    </Link>
                  );
                })}
              </div>
            )}

            {hasChoices && (
              <div className={styles.choiceGroup} role="group" aria-label="Sign in">
                {reusable.length > 0 && (
                  <span className={styles.choiceGroupLabel} aria-hidden="true">
                    Sign in
                  </span>
                )}
                {(choosesRoute
                  ? INSTAGRAM_ROUTES.map((r) => ({
                      key: r.route,
                      mark: (r.route === 'facebook_login' ? 'fb' : 'ig') as PlatformKey,
                      label: r.label,
                      sub: r.sub,
                      opens: r.route === 'facebook_login' ? 'Facebook' : 'Instagram',
                      go: () => void startConnect('ig', r.route, undefined, r.route),
                    }))
                  : [
                      {
                        key: 'other',
                        mark: oauth.platform,
                        label: `Another ${oauthName} account`,
                        sub: `Sign in on ${oauthName}, then choose ${PICK_WHAT[oauth.platform] ?? 'what to add'}.`,
                        opens: oauthName,
                        go: () => void startConnect(oauth.platform, undefined, undefined, 'other'),
                      },
                    ]
                ).map((c) => (
                  <button
                    key={c.key}
                    type="button"
                    className={styles.choice}
                    disabled={connecting}
                    onClick={c.go}
                    aria-labelledby={`choice-${c.key}`}
                    aria-describedby={`choice-${c.key}-sub`}
                  >
                    <span aria-hidden="true">
                      <PlatformIcon platform={c.mark} size={24} />
                    </span>
                    <span className={styles.choiceText}>
                      <span id={`choice-${c.key}`} className={styles.choiceLabel}>
                        {c.label}
                      </span>
                      <span id={`choice-${c.key}-sub`} className={styles.choiceSub}>
                        {opening === c.key ? `Opening ${c.opens}…` : c.sub}
                      </span>
                    </span>
                    {arrow}
                  </button>
                ))}
              </div>
            )}

            {reconnecting?.issue === 'lost_access' && (
              <p className={styles.oauthHint}>If you no longer manage it on {oauthName}, ask one of its admins to give you access first.</p>
            )}
            {reconnecting && reconnecting.scheduled > 0 && (
              <p className={styles.oauthHint}>{plural(reconnecting.scheduled, 'scheduled post')} publish once it is reconnected.</p>
            )}
            {OAUTH_NOTE[oauth.platform] && !reconnecting && <p className={styles.oauthCaption}>{OAUTH_NOTE[oauth.platform]}</p>}

            {/* Reconnecting renews a grant already given; the permissions matter when granting them. */}
            {!reconnecting && (
              <section className={styles.grant} aria-labelledby="grant-title">
                <h3 id="grant-title" className={styles.grantTitle}>
                  PayToSocial will be able to
                </h3>
                <ul className={styles.grantList}>
                  {GRANTS[oauth.platform].map((g) => (
                    <li key={g} className={styles.grantItem}>
                      <svg width="12" height="12" viewBox="0 0 16 16" fill="none" stroke="currentColor" strokeWidth="2" aria-hidden="true">
                        <path d="M3.5 8.5l3 3 6-7" />
                      </svg>
                      {g}
                    </li>
                  ))}
                  <li className={`${styles.grantItem} ${styles.grantNever}`}>
                    <svg width="12" height="12" viewBox="0 0 16 16" fill="none" stroke="currentColor" strokeWidth="1.8" aria-hidden="true">
                      <circle cx="8" cy="8" r="6" />
                      <path d="M3.8 12.2l8.4-8.4" />
                    </svg>
                    Never sees your password, reads your messages, or posts anything you did not schedule
                  </li>
                </ul>
              </section>
            )}
          </div>
        )}
      </Modal>

      <Modal
        open={!!disconnect}
        onClose={() => !disconnecting && setDisconnect(null)}
        title={`Disconnect ${disconnect?.handle ?? ''}?`}
        description={
          disconnect?.scheduled
            ? `${scheduledWill(disconnect.scheduled)} no longer go to ${disconnect.handle}.`
            : 'You can add it again at any time.'
        }
        footer={
          <>
            <Button variant="secondary" onClick={() => setDisconnect(null)} disabled={disconnecting}>
              Cancel
            </Button>
            <Button variant="danger" loading={disconnecting} onClick={confirmDisconnect}>
              Disconnect
            </Button>
          </>
        }
      />

      <Modal
        open={!!removeLogin}
        onClose={() => !removingLogin && setRemoveLogin(null)}
        title={`Remove ${removeLogin?.name ?? ''}'s login?`}
        description={`The login and all of these channels are removed. ${
          removeLoginScheduled ? `${scheduledWill(removeLoginScheduled)} no longer go to them.` : 'No scheduled posts are going to them.'
        }`}
        footer={
          <>
            <Button variant="secondary" onClick={() => setRemoveLogin(null)} disabled={removingLogin}>
              Cancel
            </Button>
            <Button variant="danger" loading={removingLogin} onClick={confirmRemoveLogin}>
              Remove login
            </Button>
          </>
        }
      >
        {removeLogin && (
          <ul className={styles.loginChannels}>
            {removeLogin.channels.map((c) => (
              <li key={c.id} className={styles.loginChannel}>
                <PlatformIcon platform={c.platform} size={16} />
                <span className={`${styles.handle} ${styles.loginChannelName}`}>{c.name}</span>
                <span className={`${styles.kind} ${styles.loginChannelKind}`}>
                  {PLATFORM_NAMES[c.platform]} · {c.kind}
                </span>
              </li>
            ))}
          </ul>
        )}
      </Modal>
    </>
  );
}
