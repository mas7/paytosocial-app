'use client';

import { useState } from 'react';

import Link from 'next/link';
import { useRouter } from 'next/navigation';

import { useDashboard } from '@/app/dashboard/DashboardContext';
import { Button } from '@/components/ds';
import { platformName } from '@/lib/platform-key';

import { type Proposal, assistantApi, assistantError } from './api';
import styles from './assistant.module.css';

const when = (iso: string) =>
  new Date(iso).toLocaleString('en-US', { weekday: 'short', month: 'short', day: 'numeric', hour: '2-digit', minute: '2-digit', hour12: false });

/** A drafted post inside the thread: what will go out, where and when, with Confirm and Discard. */
export default function ProposalCard({ proposal: initial }: { proposal: Proposal }) {
  const { workspace, isViewer } = useDashboard();
  const router = useRouter();
  const [proposal, setProposal] = useState(initial);
  const [busy, setBusy] = useState<'confirm' | 'discard' | null>(null);
  const [error, setError] = useState<string | null>(null);
  const api = assistantApi(workspace!.id);

  const act = async (kind: 'confirm' | 'discard') => {
    setBusy(kind);
    setError(null);
    try {
      if (kind === 'confirm') {
        const post = await api.confirm(proposal.id);
        setProposal((p) => ({ ...p, status: 'confirmed', post_id: post.id }));
        router.refresh();
      } else {
        setProposal(await api.discard(proposal.id));
      }
    } catch (e) {
      setError(assistantError(e, "Couldn't reach PayToSocial. Try again."));
    } finally {
      setBusy(null);
    }
  };

  return (
    <div className={styles.proposal} role="group" aria-label="Drafted post">
      <div className={styles.proposalBody}>{proposal.content}</div>
      <div className={styles.proposalMeta}>
        {proposal.targets
          .map((t) => `${t.handle ? `@${t.handle.replace(/^@/, '')}` : t.name} · ${platformName(t.platform)}`)
          .join(', ')}
        {' · '}
        {proposal.scheduled_for ? when(proposal.scheduled_for) : 'Saved as a draft'}
      </div>
      {error && <div className={styles.proposalError}>{error}</div>}
      {proposal.status === 'pending' && !isViewer && (
        <div className={styles.proposalActions}>
          <Button size="sm" loading={busy === 'confirm'} disabled={busy !== null} onClick={() => void act('confirm')}>
            {proposal.scheduled_for ? 'Schedule post' : 'Create post'}
          </Button>
          <Button size="sm" variant="ghost" loading={busy === 'discard'} disabled={busy !== null} onClick={() => void act('discard')}>
            Discard
          </Button>
        </div>
      )}
      {proposal.status === 'confirmed' && proposal.post_id && (
        <div className={styles.proposalActions}>
          <span className={styles.proposalState}>Created</span>
          <Link href={`/dashboard/posts/${proposal.post_id}`}>Open post</Link>
        </div>
      )}
      {proposal.status === 'discarded' && <span className={styles.proposalState}>Discarded</span>}
      {proposal.status === 'expired' && <span className={styles.proposalState}>Expired · ask again to redraft</span>}
    </div>
  );
}
