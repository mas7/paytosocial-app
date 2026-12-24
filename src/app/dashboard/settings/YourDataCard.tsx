'use client';

import { useState } from 'react';

import { useRouter } from 'next/navigation';

import { Button, Card, Input, Modal, useToast } from '@/components/ds';
import { apiBrowser } from '@/lib/api/browser';
import { ApiError } from '@/lib/api/errors';

import styles from './settings.module.css';

const errorMessage = (e: unknown) => (e instanceof ApiError ? (e.firstFieldError() ?? e.message) : undefined);

/**
 * Account export and deletion. Account-level, not workspace-level: Settings shows it, and so does the
 * no-workspace page, where every other dashboard page sends a user who belongs to no workspace.
 */
export default function YourDataCard({ className }: { className?: string }) {
  const router = useRouter();
  const toast = useToast();
  const [exporting, setExporting] = useState(false);
  const [accountOpen, setAccountOpen] = useState(false);
  const [accountPassword, setAccountPassword] = useState('');
  const [accountErr, setAccountErr] = useState<string | null>(null);
  const [deletingAccount, setDeletingAccount] = useState(false);

  /** The export is JSON from the API; save it as a file rather than showing it. */
  const exportData = async () => {
    setExporting(true);
    try {
      const data = await apiBrowser.get<unknown>('/api/v1/me/export');
      const url = URL.createObjectURL(new Blob([JSON.stringify(data, null, 2)], { type: 'application/json' }));
      const link = Object.assign(document.createElement('a'), { href: url, download: `paytosocial-export-${new Date().toISOString().slice(0, 10)}.json` });
      link.click();
      URL.revokeObjectURL(url);
    } catch (e) {
      toast({ title: "Couldn't export your data", description: errorMessage(e) ?? 'Try again in a moment.', tone: 'error' });
    } finally {
      setExporting(false);
    }
  };

  const deleteAccount = async () => {
    setDeletingAccount(true);
    setAccountErr(null);
    try {
      await apiBrowser.delete('/api/v1/me', { password: accountPassword });
      // The session is gone; the public home page is the only place left to go.
      router.push('/');
    } catch (e) {
      setAccountErr(errorMessage(e) ?? "Couldn't reach PayToSocial. Try again.");
      setDeletingAccount(false);
    }
  };

  const closeAccount = () => {
    setAccountOpen(false);
    setAccountPassword('');
    setAccountErr(null);
  };

  return (
    <>
      <Card className={className ?? styles.card}>
        <div className={styles.title}>Your data</div>
        <div className={styles.copy}>
          Download everything your account holds as a JSON file, or delete your account. Deleting signs you out everywhere, cancels
          your subscription and deletes every workspace you own. Transfer a workspace first to keep it for your team.
        </div>
        <div className={styles.actions}>
          <Button variant="secondary" loading={exporting} onClick={() => void exportData()}>
            Export my data
          </Button>
          <Button variant="danger" onClick={() => setAccountOpen(true)}>
            Delete account
          </Button>
        </div>
      </Card>

      <Modal
        open={accountOpen}
        onClose={closeAccount}
        title="Delete your account?"
        description="Your profile, preferences and assistant history are deleted, your subscription is cancelled, and every workspace you own is deleted for all its members. This can't be undone."
        footer={
          <>
            <Button variant="secondary" onClick={closeAccount}>
              Cancel
            </Button>
            <Button variant="danger" disabled={!accountPassword} loading={deletingAccount} onClick={() => void deleteAccount()}>
              Delete account
            </Button>
          </>
        }
      >
        <Input
          label="Password"
          type="password"
          value={accountPassword}
          onChange={(e) => setAccountPassword(e.target.value)}
          autoComplete="current-password"
          error={accountErr}
          autoFocus
        />
      </Modal>
    </>
  );
}
