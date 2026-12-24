'use client';

import { useState } from 'react';

import { useRouter } from 'next/navigation';

import { Badge, Button, Card, Modal, PlatformIcon, Toggle, useToast } from '@/components/ds';
import { apiBrowser } from '@/lib/api/browser';
import { ApiError } from '@/lib/api/errors';
import { platformKey } from '@/lib/platform-key';

import styles from './platforms.module.css';

/** `GET /api/v1/admin/platforms`: `available` is false while PayToSocial has not built the network. */
export interface PlatformSwitch {
  platform: string;
  name: string;
  enabled: boolean;
  available: boolean;
  updated_at: string | null;
}

const reason = (e: unknown) =>
  e instanceof ApiError && e.status !== 0 ? e.message : "Couldn't reach the API. Try again.";

function status(p: PlatformSwitch) {
  if (!p.available) return 'Customers see it as coming soon.';
  return p.enabled
    ? 'On: customers can connect accounts and publish.'
    : 'Off: hidden from customers; scheduled posts to it fail.';
}

export default function PlatformsClient({ platforms }: { platforms: PlatformSwitch[] }) {
  const router = useRouter();
  const toast = useToast();
  const [rows, setRows] = useState(platforms);
  const [busy, setBusy] = useState<string | null>(null);
  const [confirmOff, setConfirmOff] = useState<PlatformSwitch | null>(null);

  const save = async (p: PlatformSwitch, enabled: boolean) => {
    setBusy(p.platform);
    try {
      await apiBrowser.patch(`/api/v1/admin/platforms/${p.platform}`, { enabled });
      setRows((cur) => cur.map((r) => (r.platform === p.platform ? { ...r, enabled } : r)));
      toast({ title: `${p.name} switched ${enabled ? 'on' : 'off'}`, tone: 'success' });
      router.refresh();
    } catch (e) {
      toast({
        title: `Couldn't switch ${p.name} ${enabled ? 'on' : 'off'}`,
        description: reason(e),
        tone: 'error',
      });
    } finally {
      setBusy(null);
      setConfirmOff(null);
    }
  };

  return (
    <>
      <Card className={styles.card}>
        <div className={styles.copy}>
          A network that is switched off disappears for every workspace: its accounts are hidden,
          nobody can connect or post to it, and posts already scheduled to it fail with a clear
          reason. Switching it back on restores the hidden accounts.
        </div>
        <ul className={styles.list}>
          {rows.map((p) => (
            <li key={p.platform} className={styles.row}>
              <PlatformIcon platform={platformKey(p.platform)} size={32} />
              <span className={styles.text}>
                <b>{p.name}</b>
                <span className={styles.sub}>{status(p)}</span>
              </span>
              {!p.available && <Badge outline>Not built yet</Badge>}
              <Toggle
                checked={p.available && p.enabled}
                disabled={!p.available || busy !== null}
                onChange={(on) => (on ? void save(p, true) : setConfirmOff(p))}
              >
                <span className="sr-only">{p.name}</span>
              </Toggle>
            </li>
          ))}
        </ul>
      </Card>

      <Modal
        open={confirmOff !== null}
        onClose={() => setConfirmOff(null)}
        title={confirmOff ? `Switch off ${confirmOff.name}?` : ''}
        description={
          confirmOff
            ? `Every workspace loses ${confirmOff.name}: its accounts are hidden, nobody can connect or post to it, and posts already scheduled to it fail.`
            : undefined
        }
        footer={
          <>
            <Button variant="secondary" onClick={() => setConfirmOff(null)}>
              Cancel
            </Button>
            <Button
              variant="danger"
              loading={busy !== null}
              onClick={() => confirmOff && void save(confirmOff, false)}
            >
              Switch off
            </Button>
          </>
        }
      />
    </>
  );
}
