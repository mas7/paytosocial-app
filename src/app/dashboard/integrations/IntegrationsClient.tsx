'use client';

import { useState } from 'react';

import { useRouter } from 'next/navigation';

import {
  Button,
  Card,
  Checkbox,
  CodeBlock,
  CopyField,
  Dropdown,
  type DropdownItem,
  InlineAlert,
  Input,
  Modal,
  Tabs,
  relTime,
  useToast,
} from '@/components/ds';
import { apiBrowser } from '@/lib/api/browser';
import { ApiError } from '@/lib/api/errors';

import styles from './integrations.module.css';

export interface ApiKeyDto {
  id: string;
  name: string;
  prefix: string;
  status: 'active' | 'revoked' | 'expired';
  lastUsedAt: string | null;
  createdAt: string;
}

export interface WebhookDto {
  id: string;
  url: string;
  events: number;
  status: 'active' | 'disabled' | 'failed';
  lastSuccessAt: string | null;
  lastFailureAt: string | null;
}

/** Laravel's ApiScope values, except `admin` (the "Full access" box). */
const SCOPES: { value: string; label: string }[] = [
  { value: 'posts:read', label: 'Read posts' },
  { value: 'posts:write', label: 'Create and edit posts' },
  { value: 'accounts:read', label: 'Read accounts' },
  { value: 'accounts:write', label: 'Connect and disconnect accounts' },
  { value: 'media:read', label: 'Read media' },
  { value: 'media:write', label: 'Upload media' },
  { value: 'webhooks:read', label: 'Read webhooks' },
  { value: 'webhooks:write', label: 'Manage webhooks' },
  { value: 'analytics:read', label: 'Read analytics' },
  { value: 'billing:read', label: 'Read billing' },
  { value: 'workspaces:read', label: 'Read workspace' },
  { value: 'workspaces:write', label: 'Manage team' },
];

/** A webhook delivery as `GET …/webhooks/{id}/deliveries` returns it. */
interface Delivery {
  id: string;
  event_type: string;
  status: 'pending' | 'succeeded' | 'failed';
  attempts: number;
  last_response_status: number | null;
  last_error: string | null;
  created_at: string;
}

const EVENTS: DropdownItem[] = [
  {
    group: 'Posts',
    options: [
      'post.created',
      'post.scheduled',
      'post.publishing',
      'post.published',
      'post.failed',
      'post.deleted',
    ].map((v) => ({ value: v, label: v })),
  },
  {
    group: 'Accounts',
    options: ['account.connected', 'account.disconnected', 'account.reconnect_required'].map((v) => ({
      value: v,
      label: v,
    })),
  },
];

const API = (process.env.NEXT_PUBLIC_API_URL ?? 'https://api.paytosocial.com').replace(/\/$/, '');

/** Channel ids come from `GET /api/v1/channels`. */
const CODE = [
  {
    label: 'curl',
    code: `curl ${API}/api/v1/posts \\
  -H "Authorization: Bearer ptsl_live_…" \\
  -H "Content-Type: application/json" \\
  -d '{
    "content": "Three lessons from Q3…",
    "targets": [{ "channel_id": "CHANNEL_ID" }],
    "scheduled_for": "2026-09-18T09:00:00+02:00"
  }'`,
  },
  {
    label: 'JavaScript',
    code: `const res = await fetch('${API}/api/v1/posts', {
  method: 'POST',
  headers: {
    Authorization: \`Bearer \${process.env.PTS_KEY}\`,
    'Content-Type': 'application/json',
  },
  body: JSON.stringify({
    content: 'Three lessons from Q3…',
    targets: [{ channel_id: 'CHANNEL_ID' }],
    scheduled_for: '2026-09-18T09:00:00+02:00',
  }),
});
// publishes automatically at scheduled_for`,
  },
  {
    label: 'Python',
    code: `import os, requests

requests.post(
    "${API}/api/v1/posts",
    headers={"Authorization": f"Bearer {os.environ['PTS_KEY']}"},
    json={
        "content": "Three lessons from Q3…",
        "targets": [{"channel_id": "CHANNEL_ID"}],
        "scheduled_for": "2026-09-18T09:00:00+02:00",
    },
)`,
  },
];

const HOOK_STATUS: Record<WebhookDto['status'], { label: string; cls: string }> = {
  active: { label: 'Healthy', cls: styles.stOk },
  failed: { label: 'Failing', cls: styles.stBad },
  disabled: { label: 'Disabled', cls: styles.stOff },
};

const fmtDate = (iso: string) =>
  new Date(iso).toLocaleDateString('en-US', { month: 'short', day: 'numeric' });

/** The API's reason for a refused request, or a plain fallback. */
const reason = (e: unknown, fallback: string) =>
  e instanceof ApiError && e.status !== 0 ? (e.firstFieldError() ?? e.message) : fallback;

function deliveryLine(d: Delivery): string {
  const http = d.last_response_status ? ` · HTTP ${d.last_response_status}` : '';
  if (d.status === 'succeeded') return `Delivered${http}`;
  if (d.status === 'pending') return `Retrying${http} · ${d.attempts} attempt${d.attempts === 1 ? '' : 's'}`;
  return `Failed${http} · ${d.attempts} attempt${d.attempts === 1 ? '' : 's'}`;
}

export default function IntegrationsClient({
  keys,
  webhooks,
  workspaceId,
}: {
  keys: ApiKeyDto[];
  webhooks: WebhookDto[];
  workspaceId: string;
}) {
  const router = useRouter();
  const toast = useToast();
  const base = `/api/v1/workspaces/${workspaceId}`;
  const [tab, setTab] = useState<'keys' | 'hooks'>('keys');

  // create key
  const [keyOpen, setKeyOpen] = useState(false);
  const [keyName, setKeyName] = useState('');
  const [scopes, setScopes] = useState<string[]>([]);
  const [keyErr, setKeyErr] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);
  const [rawKey, setRawKey] = useState<string | null>(null);
  const [revoke, setRevoke] = useState<ApiKeyDto | null>(null);

  // webhooks
  const [hookOpen, setHookOpen] = useState(false);
  const [hookUrl, setHookUrl] = useState('');
  const [hookEvents, setHookEvents] = useState<string[]>([]);
  const [hookErr, setHookErr] = useState<string | null>(null);
  const [secret, setSecret] = useState<string | null>(null);
  const [remove, setRemove] = useState<WebhookDto | null>(null);
  const [pending, setPending] = useState<string | null>(null);

  // delivery log
  const [log, setLog] = useState<{ hook: WebhookDto; deliveries: Delivery[] | null } | null>(null);

  const isAdmin = scopes.includes('admin');
  const toggleScope = (s: string) => {
    if (s === 'admin') return setScopes(isAdmin ? [] : ['admin']);
    setScopes((cur) =>
      cur.includes(s) ? cur.filter((x) => x !== s) : [...cur.filter((x) => x !== 'admin'), s]
    );
  };

  const resetKey = () => {
    setKeyOpen(false);
    setKeyName('');
    setScopes([]);
    setKeyErr(null);
  };

  const createKey = async () => {
    setBusy(true);
    setKeyErr(null);
    try {
      const data = await apiBrowser.post<{ raw_key: string }>(`${base}/api-keys`, {
        name: keyName.trim(),
        scopes,
      });
      resetKey();
      setRawKey(data.raw_key);
    } catch (e) {
      setKeyErr(reason(e, 'Could not create the key'));
    } finally {
      setBusy(false);
    }
  };

  const doRevoke = async () => {
    if (!revoke) return;
    setBusy(true);
    try {
      await apiBrowser.post(`${base}/api-keys/${revoke.id}/revoke`);
      toast({ title: 'Key revoked', description: revoke.name, tone: 'success' });
      setRevoke(null);
      router.refresh();
    } catch {
      toast({ title: 'Could not revoke the key', tone: 'error' });
    } finally {
      setBusy(false);
    }
  };

  const addHook = async () => {
    setBusy(true);
    setHookErr(null);
    try {
      const { data } = await apiBrowser.post<{ data: { secret: string } }>(`${base}/webhooks`, {
        url: hookUrl.trim(),
        events: hookEvents,
      });
      setHookOpen(false);
      setHookUrl('');
      setHookEvents([]);
      setSecret(data.secret);
    } catch (e) {
      setHookErr(reason(e, 'Could not add the endpoint'));
    } finally {
      setBusy(false);
    }
  };

  const setStatus = async (h: WebhookDto, status: 'active' | 'disabled') => {
    setPending(h.id);
    try {
      await apiBrowser.patch(`${base}/webhooks/${h.id}`, { status });
      toast({
        title: status === 'active' ? 'Endpoint enabled' : 'Endpoint disabled',
        description: h.url,
        tone: 'success',
      });
      router.refresh();
    } catch {
      toast({ title: 'Could not update the endpoint', tone: 'error' });
    } finally {
      setPending(null);
    }
  };

  const doRemove = async () => {
    if (!remove) return;
    setBusy(true);
    try {
      await apiBrowser.delete(`${base}/webhooks/${remove.id}`);
      toast({ title: 'Endpoint removed', description: remove.url, tone: 'success' });
      setRemove(null);
      router.refresh();
    } catch {
      toast({ title: 'Could not remove the endpoint', tone: 'error' });
    } finally {
      setBusy(false);
    }
  };

  const openLog = async (hook: WebhookDto) => {
    setLog({ hook, deliveries: null });
    try {
      const { data } = await apiBrowser.get<{ data: { deliveries: Delivery[] } }>(`${base}/webhooks/${hook.id}/deliveries?limit=20`);
      setLog({ hook, deliveries: data.deliveries });
    } catch (e) {
      setLog(null);
      toast({ title: "Couldn't load deliveries", description: reason(e, 'Try again in a moment.'), tone: 'error' });
    }
  };

  const redeliver = async (hook: WebhookDto, d: Delivery) => {
    setPending(d.id);
    try {
      await apiBrowser.post(`${base}/webhooks/${hook.id}/deliveries/${d.id}/redeliver`);
      toast({ title: 'Redelivery queued', description: d.event_type, tone: 'success' });
    } catch (e) {
      toast({ title: "Couldn't redeliver", description: reason(e, 'Try again in a moment.'), tone: 'error' });
    } finally {
      setPending(null);
    }
  };

  // The server decides which URLs are allowed (https, public hosts; local receivers in development).
  const validUrl = /^https?:\/\/.+/.test(hookUrl.trim());

  return (
    <>
      <Tabs
        aria-label="Integrations"
        items={[
          { value: 'keys', label: 'API keys', count: keys.length },
          { value: 'hooks', label: 'Webhooks', count: webhooks.length },
        ]}
        value={tab}
        onChange={setTab}
      />

      {tab === 'keys' ? (
        <>
          <Card padded={false} className={styles.listCard}>
            <div className={styles.head}>
              <span className={styles.title}>API keys</span>
              <Button size="sm" onClick={() => setKeyOpen(true)}>
                Create API key
              </Button>
            </div>
            {keys.map((k) => (
              <div key={k.id} className={styles.row}>
                <code className={styles.prefix}>{k.prefix}…</code>
                <span className={styles.name}>{k.name}</span>
                <span className={styles.meta}>Created {fmtDate(k.createdAt)}</span>
                <span className={styles.meta}>
                  {k.lastUsedAt ? `Used ${relTime(new Date(k.lastUsedAt))}` : 'Never used'}
                </span>
                {k.status === 'active' ? (
                  <button type="button" className={styles.revoke} onClick={() => setRevoke(k)}>
                    Revoke
                  </button>
                ) : (
                  <span className={styles.dead}>
                    {k.status === 'revoked' ? 'Revoked' : 'Expired'}
                  </span>
                )}
              </div>
            ))}
            {keys.length === 0 && (
              <div className={styles.empty}>
                No keys. Create one to call <code>/api/v1</code>.
              </div>
            )}
          </Card>

          <div className={styles.codeWrap}>
            <div className={styles.title}>Create a post from your code</div>
            <CodeBlock tabs={CODE} />
          </div>
        </>
      ) : (
        <Card padded={false} className={styles.listCard}>
          <div className={styles.head}>
            <span className={styles.title}>Webhooks</span>
            <Button size="sm" onClick={() => setHookOpen(true)}>
              Add endpoint
            </Button>
          </div>
          <p className={styles.note}>
            Each delivery is signed the{' '}
            <a href="https://www.standardwebhooks.com/" target="_blank" rel="noreferrer">
              Standard Webhooks
            </a>{' '}
            way: verify <code>webhook-signature</code> with your endpoint&apos;s signing secret. Failed deliveries retry for about a day.
          </p>
          {webhooks.map((h) => {
            const st = HOOK_STATUS[h.status];
            const last = h.lastSuccessAt
              ? `200 · ${relTime(new Date(h.lastSuccessAt))}`
              : h.lastFailureAt
                ? `Failed ${relTime(new Date(h.lastFailureAt))}`
                : 'No deliveries yet';
            return (
              <div key={h.id} className={styles.row}>
                <code className={styles.url}>{h.url}</code>
                <span className={styles.meta}>
                  {h.events} event{h.events === 1 ? '' : 's'}
                </span>
                <span className={`${styles.status} ${st.cls}`}>
                  <span className={styles.dot} />
                  {st.label}
                </span>
                <span className={styles.meta}>{last}</span>
                <Button size="sm" variant="ghost" aria-label={`Deliveries for ${h.url}`} onClick={() => void openLog(h)}>
                  Deliveries
                </Button>
                <Button
                  size="sm"
                  variant="secondary"
                  loading={pending === h.id}
                  onClick={() => setStatus(h, h.status === 'active' ? 'disabled' : 'active')}
                >
                  {h.status === 'active' ? 'Disable' : 'Enable'}
                </Button>
                <button
                  type="button"
                  className={styles.x}
                  aria-label={`Remove ${h.url}`}
                  onClick={() => setRemove(h)}
                >
                  ×
                </button>
              </div>
            );
          })}
          {webhooks.length === 0 && <div className={styles.empty}>No endpoints yet.</div>}
        </Card>
      )}

      {/* create key */}
      <Modal
        open={keyOpen}
        onClose={resetKey}
        title="Create API key"
        description="Scoped to this workspace. The key is shown once."
        footer={
          <>
            <Button variant="secondary" onClick={resetKey}>
              Cancel
            </Button>
            <Button
              loading={busy}
              disabled={!keyName.trim() || scopes.length === 0}
              onClick={createKey}
            >
              Create key
            </Button>
          </>
        }
      >
        <div className={styles.form}>
          {keyErr && <InlineAlert tone="danger">{keyErr}</InlineAlert>}
          <Input
            label="Name"
            value={keyName}
            onChange={(e) => setKeyName(e.target.value)}
            placeholder="Zapier, CI, mobile app…"
            autoFocus
          />
          <div className={styles.field}>
            <span className={styles.label}>Scopes</span>
            <Checkbox checked={isAdmin} onChange={() => toggleScope('admin')}>
              Full access{' '}
              <span className={styles.hint}>· everything, replaces the scopes below</span>
            </Checkbox>
            <div className={styles.scopes}>
              {SCOPES.map((s) => (
                <Checkbox
                  key={s.value}
                  checked={scopes.includes(s.value)}
                  disabled={isAdmin}
                  onChange={() => toggleScope(s.value)}
                >
                  {s.label} <code className={styles.scopeCode}>{s.value}</code>
                </Checkbox>
              ))}
            </div>
          </div>
        </div>
      </Modal>

      {/* new key shown once */}
      <Modal
        open={!!rawKey}
        onClose={() => {
          setRawKey(null);
          router.refresh();
        }}
        title="Your new API key"
        description="Copy it now. You won't see it again."
        footer={
          <Button
            onClick={() => {
              setRawKey(null);
              router.refresh();
            }}
          >
            I&apos;ve saved it
          </Button>
        }
      >
        <div className={styles.form}>
          <CopyField label="API key" value={rawKey ?? ''} />
          <InlineAlert tone="warning">
            We only store a hash. Lose it and you&apos;ll need to create a new key.
          </InlineAlert>
        </div>
      </Modal>

      {/* revoke */}
      <Modal
        open={!!revoke}
        onClose={() => setRevoke(null)}
        title={`Revoke ${revoke?.name ?? 'key'}?`}
        description="Requests using this key fail immediately. This can't be undone."
        footer={
          <>
            <Button variant="secondary" onClick={() => setRevoke(null)}>
              Cancel
            </Button>
            <Button variant="danger" loading={busy} onClick={doRevoke}>
              Revoke
            </Button>
          </>
        }
      >
        {revoke && <code className={styles.prefix}>{revoke.prefix}…</code>}
      </Modal>

      {/* add endpoint */}
      <Modal
        open={hookOpen}
        onClose={() => setHookOpen(false)}
        title="Add endpoint"
        description="We POST a signed JSON body for each selected event."
        footer={
          <>
            <Button variant="secondary" onClick={() => setHookOpen(false)}>
              Cancel
            </Button>
            <Button
              loading={busy}
              disabled={!validUrl || hookEvents.length === 0}
              onClick={addHook}
            >
              Add endpoint
            </Button>
          </>
        }
      >
        <div className={styles.form}>
          {hookErr && <InlineAlert tone="danger">{hookErr}</InlineAlert>}
          <Input
            label="Endpoint URL"
            mono
            value={hookUrl}
            onChange={(e) => setHookUrl(e.target.value)}
            placeholder="https://example.com/hooks/paytosocial"
            autoFocus
          />
          <Dropdown
            label="Events"
            items={EVENTS}
            multi
            values={hookEvents}
            onChange={setHookEvents}
            placeholder="Choose events"
          />
        </div>
      </Modal>

      {/* secret shown once */}
      <Modal
        open={!!secret}
        onClose={() => {
          setSecret(null);
          router.refresh();
        }}
        title="Endpoint added"
        description="Copy the signing secret now. You won't see it again."
        footer={
          <Button
            onClick={() => {
              setSecret(null);
              router.refresh();
            }}
          >
            I&apos;ve saved it
          </Button>
        }
      >
        <div className={styles.form}>
          <CopyField label="Webhook signing secret" value={secret ?? ''} />
          <InlineAlert tone="warning">
            Use it to verify the <code>webhook-signature</code> header on every delivery (Standard Webhooks).
          </InlineAlert>
        </div>
      </Modal>

      {/* delivery log */}
      <Modal
        open={!!log}
        onClose={() => setLog(null)}
        title="Recent deliveries"
        description={log?.hook.url}
        footer={
          <Button variant="secondary" onClick={() => setLog(null)}>
            Close
          </Button>
        }
      >
        {log && log.deliveries === null && <div className={styles.empty}>Loading…</div>}
        {log?.deliveries?.length === 0 && <div className={styles.empty}>No deliveries yet.</div>}
        {log?.deliveries && log.deliveries.length > 0 && (
          <ul className={styles.deliveries}>
            {log.deliveries.map((d) => (
              <li key={d.id} className={styles.delivery}>
                <div className={styles.deliveryText}>
                  <code>{d.event_type}</code>
                  <span className={styles.meta}>
                    {deliveryLine(d)} · {relTime(new Date(d.created_at))}
                  </span>
                  {d.last_error && d.status !== 'succeeded' && <span className={styles.deliveryError}>{d.last_error}</span>}
                </div>
                <Button size="sm" variant="secondary" loading={pending === d.id} onClick={() => void redeliver(log.hook, d)}>
                  Redeliver
                </Button>
              </li>
            ))}
          </ul>
        )}
      </Modal>

      {/* remove endpoint */}
      <Modal
        open={!!remove}
        onClose={() => setRemove(null)}
        title="Remove endpoint?"
        description="Deliveries to this URL stop immediately."
        footer={
          <>
            <Button variant="secondary" onClick={() => setRemove(null)}>
              Cancel
            </Button>
            <Button variant="danger" loading={busy} onClick={doRemove}>
              Remove
            </Button>
          </>
        }
      >
        {remove && <code className={styles.url}>{remove.url}</code>}
      </Modal>
    </>
  );
}
