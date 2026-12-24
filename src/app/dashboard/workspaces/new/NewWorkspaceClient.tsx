'use client';

import { useState } from 'react';

import { useRouter } from 'next/navigation';

import { Button, Card, InlineAlert, Input, useToast } from '@/components/ds';
import { useWorkspace } from '@/contexts/WorkspaceContext';
import { apiBrowser } from '@/lib/api/browser';
import type { Resource, Workspace } from '@/lib/api/contracts';
import { ApiError } from '@/lib/api/errors';

import YourDataCard from '../../settings/YourDataCard';
import styles from './new.module.css';

export default function NewWorkspaceClient({ noWorkspace }: { noWorkspace: boolean }) {
  const router = useRouter();
  const toast = useToast();
  const { userWorkspaces, setUserWorkspaces, setActiveWorkspace } = useWorkspace();
  const [name, setName] = useState('');
  const [error, setError] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);

  const create = async () => {
    setBusy(true);
    setError(null);
    try {
      const { data } = await apiBrowser.post<Resource<Workspace>>('/api/v1/workspaces', { name: name.trim() });
      // The creator owns the new workspace.
      const ws: Workspace = { ...data, role: 'owner' };
      setUserWorkspaces([...userWorkspaces, ws]);
      setActiveWorkspace(ws);
      toast({
        title: 'Workspace created',
        description: `${ws.name} is ready. Connect its social accounts next.`,
        tone: 'success',
      });
      router.push('/dashboard');
      router.refresh();
    } catch (e) {
      setError(e instanceof ApiError ? (e.firstFieldError() ?? e.message) : 'Could not create the workspace');
      setBusy(false);
    }
  };

  return (
    <div className={styles.wrap}>
      <Card className={styles.card}>
        {noWorkspace && <InlineAlert tone="info">You need a workspace to continue.</InlineAlert>}
        <form
          className={styles.form}
          onSubmit={(e) => {
            e.preventDefault();
            if (name.trim() && !busy) create();
          }}
        >
          <Input
            label="Workspace name"
            value={name}
            onChange={(e) => setName(e.target.value)}
            placeholder="Acme Studio"
            maxLength={50}
            autoFocus
            error={error}
            helper="You can rename it later."
          />
          <div className={styles.actions}>
            {!noWorkspace && (
              <Button type="button" variant="secondary" onClick={() => router.back()}>
                Cancel
              </Button>
            )}
            <Button type="submit" disabled={!name.trim()} loading={busy} className={styles.grow}>
              Create workspace
            </Button>
          </div>
        </form>
      </Card>
      {/* With no workspace every other dashboard page redirects here, so the account controls must be reachable. */}
      {noWorkspace && <YourDataCard className={styles.card} />}
    </div>
  );
}
