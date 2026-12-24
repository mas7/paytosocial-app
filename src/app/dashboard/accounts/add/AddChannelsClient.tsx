'use client';

import { useCallback, useEffect, useState } from 'react';

import { useRouter } from 'next/navigation';

import { Avatar, Button, Checkbox, EmptyState, InlineAlert, PlatformIcon, useToast } from '@/components/ds';
import { PLATFORM_NAMES, type PlatformKey } from '@/components/sections/hero-plan/platforms';
import { apiBrowser } from '@/lib/api/browser';
import type { ApiDestination } from '@/lib/api/contracts';
import { ApiError } from '@/lib/api/errors';
import { channelKindLabel, platformKey } from '@/lib/platform-key';

import PageHeader from '../../PageHeader';
import styles from './add.module.css';

type Load = { state: 'loading' } | { state: 'error'; message: string } | { state: 'ready'; destinations: ApiDestination[] };

const ACCOUNTS = '/dashboard/accounts';

/** What one network calls the things you pick here, singular and plural. */
const NOUN: Partial<Record<PlatformKey, [string, string]>> = {
  fb: ['Page', 'Pages'],
  li: ['page', 'pages'],
  ig: ['account', 'accounts'],
};

/** The API's own message for a refused request; a plain fallback when it never answered. */
function message(error: unknown, fallback: string): string {
  return error instanceof ApiError && error.status !== 0 ? (error.firstFieldError() ?? error.message) : fallback;
}

function initials(name: string): string {
  return (
    name
      .split(/[\s._-]+/)
      .filter(Boolean)
      .slice(0, 2)
      .map((w) => w[0]!.toUpperCase())
      .join('') || '?'
  );
}

const handleOf = (d: ApiDestination) => (d.handle ? `@${d.handle.replace(/^@/, '')}` : null);

/**
 * "Add Facebook Pages": everything one login can publish to on one network, read live from the network.
 * What is already added sits in its own section; what cannot be published to is shown, disabled, with the
 * reason. Only the ticked ids are sent; the server re-reads the list and takes names and tokens from there.
 */
export default function AddChannelsClient({
  workspaceId,
  connectionId,
  platform,
  loginName,
}: {
  workspaceId: string;
  connectionId: string;
  platform: string;
  /** Whose login this is, for "From Dana Rivera's Facebook account". */
  loginName?: string | null;
}) {
  const router = useRouter();
  const toast = useToast();
  const [load, setLoad] = useState<Load>({ state: 'loading' });
  const [ticked, setTicked] = useState<string[]>([]);
  const [adding, setAdding] = useState(false);
  const [reconnecting, setReconnecting] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const base = `/api/v1/workspaces/${workspaceId}`;
  const key = platformKey(platform);
  const network = PLATFORM_NAMES[key];
  const [one, many] = NOUN[key] ?? ['channel', 'channels'];
  const count = (n: number) => `${n} ${n === 1 ? one : many}`;

  /** The list is read live from the network each time, never cached. */
  const fetchDestinations = useCallback(() => {
    const query = new URLSearchParams({ platform });
    apiBrowser
      .get<{ data: { destinations: ApiDestination[] } }>(`${base}/connections/${encodeURIComponent(connectionId)}/destinations?${query}`)
      .then(({ data }) => setLoad({ state: 'ready', destinations: data.destinations }))
      .catch((e: unknown) => setLoad({ state: 'error', message: message(e, 'Please try again.') }));
  }, [base, connectionId, platform]);

  useEffect(() => {
    fetchDestinations();
  }, [fetchDestinations]);

  const retry = () => {
    setLoad({ state: 'loading' });
    fetchDestinations();
  };

  const all = load.state === 'ready' ? load.destinations : [];
  // Three groups: what can be ticked, what cannot be published to (with why), and what is already here.
  const added = all.filter((d) => d.channel_id !== null);
  const addable = all.filter((d) => d.channel_id === null && d.can_publish);
  const blocked = all.filter((d) => d.channel_id === null && !d.can_publish);
  // Rows name their kind only when the kinds differ (a LinkedIn profile next to company pages).
  const mixedKinds = new Set(all.map((d) => d.kind)).size > 1;

  const toggle = (id: string) => setTicked((t) => (t.includes(id) ? t.filter((x) => x !== id) : [...t, id]));
  const allTicked = addable.length > 0 && addable.every((d) => ticked.includes(d.external_id));
  const toggleAll = () => setTicked(allTicked ? [] : addable.map((d) => d.external_id));

  const add = async () => {
    if (load.state !== 'ready') return;
    setAdding(true);
    setError(null);
    // Keep the provider's order, whatever order things were ticked in.
    const ids = load.destinations.map((d) => d.external_id).filter((id) => ticked.includes(id));
    try {
      await apiBrowser.post(`${base}/connections/${encodeURIComponent(connectionId)}/channels`, { platform, external_ids: ids });
      toast({ title: `Added ${ids.length} ${network} ${ids.length === 1 ? one : many}`, tone: 'success' });
      router.push(ACCOUNTS);
    } catch (e) {
      setError(message(e, "Couldn't add them. Please try again."));
      setAdding(false);
    }
  };

  /** Sends the person through the network's permission dialog again, to grant more of them. */
  const reconnect = async () => {
    setReconnecting(true);
    try {
      const { data } = await apiBrowser.post<{ data: { authorization_url: string } }>(`${base}/social-accounts/oauth/${encodeURIComponent(platform)}`, {
        return_url: ACCOUNTS,
      });
      window.location.href = data.authorization_url;
    } catch (e) {
      toast({ title: "Couldn't start the connection", description: message(e, 'Please try again.'), tone: 'error' });
      setReconnecting(false);
    }
  };

  const signInAgain = (
    <Button variant="secondary" size="sm" loading={reconnecting} onClick={reconnect}>
      Sign in to {network} again
    </Button>
  );
  const whyMissing =
    key === 'fb' || key === 'ig'
      ? `${network} only lists the ${many} you ticked when you approved PayToSocial.`
      : `${network} only lists the ${many} this account can publish to.`;

  return (
    <>
      <PageHeader
        title={
          <span className={styles.title}>
            <span aria-hidden="true">
              <PlatformIcon platform={key} size={32} />
            </span>
            Add {network} {many}
          </span>
        }
        subline={`${loginName ? `From ${loginName}'s ${network} account.` : ''}${
          load.state !== 'ready' || addable.length > 0 ? `${loginName ? ' ' : ''}Tick the ${many} PayToSocial should publish to.` : ''
        }`}
      />

      {load.state === 'loading' && (
        <ul className={styles.grid} role="status" aria-label={`Loading your ${network} ${many}`}>
          {[0, 1, 2].map((i) => (
            <li key={i} className={`${styles.tile} ${styles.skeleton}`} aria-hidden="true">
              <span className={styles.skeletonAvatar} />
              <span className={styles.skeletonLines}>
                <span />
                <span />
              </span>
            </li>
          ))}
        </ul>
      )}

      {load.state === 'error' && (
        <EmptyState
          title={`Couldn't load your ${network} ${many}`}
          description={load.message}
          actions={
            <>
              <Button variant="secondary" href={ACCOUNTS}>
                Back to accounts
              </Button>
              <Button onClick={retry}>Try again</Button>
            </>
          }
        />
      )}

      {load.state === 'ready' && all.length === 0 && (
        <EmptyState
          title={`No ${many} to add from this account`}
          description={`${whyMissing} Sign in again and tick the ones you want.`}
          actions={
            <>
              <Button variant="secondary" href={ACCOUNTS}>
                Back to accounts
              </Button>
              <Button loading={reconnecting} onClick={reconnect}>
                Sign in to {network} again
              </Button>
            </>
          }
        />
      )}

      {load.state === 'ready' && all.length > 0 && (
        <div className={styles.stack}>
          {addable.length > 0 ? (
            <section className={styles.group} aria-label="To add">
              <div className={styles.toolbar}>
                {addable.length > 1 ? (
                  <Checkbox checked={allTicked} indeterminate={ticked.length > 0 && !allTicked} onChange={toggleAll} aria-label="Select all">
                    <span className={styles.toolbarLabel}>
                      Select all · <span className="ds-mono-num">{ticked.length}</span> of <span className="ds-mono-num">{addable.length}</span> selected
                    </span>
                  </Checkbox>
                ) : (
                  <span className={styles.toolbarLabel}>Tick it to add it</span>
                )}
                <div className={styles.toolbarActions}>
                  <Button variant="secondary" onClick={() => router.push(ACCOUNTS)} disabled={adding}>
                    Cancel
                  </Button>
                  <Button onClick={add} loading={adding} disabled={ticked.length === 0}>
                    {ticked.length ? `Add ${count(ticked.length)}` : `Add ${many}`}
                  </Button>
                </div>
              </div>
              {error && <InlineAlert tone="danger">{error}</InlineAlert>}
              <ul className={styles.grid}>
                {addable.map((d) => (
                  <li key={d.external_id} aria-label={d.name} className={styles.item}>
                    <Checkbox
                      className={`${styles.tile} ${ticked.includes(d.external_id) ? styles.tileOn : ''}`}
                      checked={ticked.includes(d.external_id)}
                      onChange={() => toggle(d.external_id)}
                      aria-label={d.name}
                    >
                      <Avatar size={40} initials={initials(d.name)} src={d.avatar_url ?? undefined} name={d.name} />
                      <span className={styles.text}>
                        <span className={styles.name}>{d.name}</span>
                        {(handleOf(d) || mixedKinds) && (
                          <span className={styles.meta}>
                            {handleOf(d) && <span>{handleOf(d)}</span>}
                            {handleOf(d) && mixedKinds && <span aria-hidden="true">·</span>}
                            {mixedKinds && <span>{channelKindLabel(d.kind)}</span>}
                          </span>
                        )}
                      </span>
                    </Checkbox>
                  </li>
                ))}
              </ul>
            </section>
          ) : (
            <div className={styles.nothing}>
              <div>
                <h2 className={styles.nothingTitle}>Nothing new to add</h2>
                <p className={styles.nothingText}>
                  {blocked.length
                    ? `${blocked.length === 1 ? blocked[0]!.name : count(blocked.length)} ${blocked.length === 1 ? 'needs' : 'need'} more access on ${network} before PayToSocial can publish to ${blocked.length === 1 ? 'it' : 'them'}. Ask a ${one} admin for it, then sign in again.`
                    : `Every ${one} this account can publish to is already added. ${whyMissing}`}
                </p>
              </div>
              <div className={styles.nothingActions}>
                <Button variant="secondary" href={ACCOUNTS}>
                  Back to accounts
                </Button>
                <Button loading={reconnecting} onClick={reconnect}>
                  Sign in to {network} again
                </Button>
              </div>
            </div>
          )}

          {blocked.length > 0 && (
            <section className={styles.group} aria-label="Can't add">
              <h2 className={styles.groupTitle}>
                Can&apos;t add <span className="ds-mono-num">{blocked.length}</span>
              </h2>
              <ul className={styles.grid}>
                {blocked.map((d) => (
                  <li key={d.external_id} className={`${styles.tile} ${styles.tileBlocked}`}>
                    <Avatar size={40} initials={initials(d.name)} src={d.avatar_url ?? undefined} name={d.name} />
                    <span className={styles.text}>
                      <span className={styles.name}>{d.name}</span>
                      {d.reason && <span className={styles.reason}>{d.reason}</span>}
                    </span>
                  </li>
                ))}
              </ul>
            </section>
          )}

          {added.length > 0 && (
            <section className={styles.group} aria-label="Already added">
              <h2 className={styles.groupTitle}>
                Already added <span className="ds-mono-num">{added.length}</span>
              </h2>
              <ul className={styles.grid}>
                {added.map((d) => (
                  <li key={d.external_id} className={`${styles.tile} ${styles.tileAdded}`}>
                    <Avatar size={40} initials={initials(d.name)} src={d.avatar_url ?? undefined} name={d.name} />
                    <span className={styles.text}>
                      <span className={styles.name}>{d.name}</span>
                      {handleOf(d) && <span className={styles.meta}>{handleOf(d)}</span>}
                    </span>
                    <svg className={styles.addedTick} width="16" height="16" viewBox="0 0 16 16" fill="none" stroke="currentColor" strokeWidth="2" aria-hidden="true">
                      <path d="M3.5 8.5l3 3 6-7" />
                    </svg>
                  </li>
                ))}
              </ul>
            </section>
          )}

          {addable.length > 0 && (
            <p className={styles.missing}>
              <span>
                <strong>Missing a {one}?</strong> {whyMissing}
              </span>
              {signInAgain}
            </p>
          )}
        </div>
      )}
    </>
  );
}
