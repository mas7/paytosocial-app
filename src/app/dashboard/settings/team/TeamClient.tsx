'use client';

import { useState } from 'react';

import { useRouter } from 'next/navigation';

import { Avatar, Badge, Button, Card, Dropdown, Input, Menu, Modal, useToast, type MenuItem } from '@/components/ds';
import { apiBrowser } from '@/lib/api/browser';
import { ROLE_HELP, ROLE_LABEL, type WorkspaceRole } from '@/lib/permissions';

import { useDashboard } from '../../DashboardContext';
import { initials } from '../../Sidebar';
import styles from './team.module.css';

export interface MemberDto {
  id: string;
  userId: string;
  name: string;
  email: string;
  role: WorkspaceRole;
}

export interface InviteDto {
  id: string;
  email: string;
  role: 'admin' | 'member' | 'viewer';
  expiresAt: string;
}

type InviteRole = InviteDto['role'];

const ROLES: { value: InviteRole; label: string; sub: string }[] = [
  { value: 'admin', label: 'Admin', sub: 'Team, settings, keys · sees billing' },
  { value: 'member', label: 'Member', sub: 'Posts, accounts, templates' },
  { value: 'viewer', label: 'Viewer', sub: 'Read-only' },
];

const EMAIL = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;

function expiresIn(iso: string) {
  const days = Math.ceil((Date.parse(iso) - Date.now()) / 864e5);
  if (days <= 0) return 'expired';
  if (days === 1) return 'expires tomorrow';
  return `expires in ${days} days`;
}

export default function TeamClient({ members, invites, workspaceId }: { members: MemberDto[]; invites: InviteDto[]; workspaceId: string }) {
  const d = useDashboard();
  const router = useRouter();
  const toast = useToast();

  const [email, setEmail] = useState('');
  const [role, setRole] = useState<InviteRole>('member');
  const [sending, setSending] = useState(false);
  const [removing, setRemoving] = useState<MemberDto | null>(null);
  const [busy, setBusy] = useState<string | null>(null);

  const base = `/api/v1/workspaces/${workspaceId}`;
  const taken = new Set([...members.map((m) => m.email.toLowerCase()), ...invites.map((i) => i.email.toLowerCase())]);
  const clean = email.trim().toLowerCase();
  const duplicate = taken.has(clean);
  const canSend = EMAIL.test(clean) && !duplicate && !sending;

  const invite = async () => {
    setSending(true);
    try {
      await apiBrowser.post(`${base}/invitations`, { email: clean, role });
      toast({ title: 'Invitation sent', description: `${clean} · ${role}`, tone: 'success' });
      setEmail('');
      router.refresh();
    } catch (e) {
      toast({ title: 'Could not send the invitation', description: e instanceof Error ? e.message : undefined, tone: 'error' });
    } finally {
      setSending(false);
    }
  };

  const changeRole = async (m: MemberDto, next: WorkspaceRole) => {
    if (next === m.role) return;
    setBusy(m.id);
    try {
      await apiBrowser.patch(`${base}/members/${m.id}`, { role: next });
      toast({ title: `${m.name} is now ${next}`, tone: 'success' });
      router.refresh();
    } catch (e) {
      toast({ title: 'Could not change the role', description: e instanceof Error ? e.message : undefined, tone: 'error' });
    } finally {
      setBusy(null);
    }
  };

  const remove = async () => {
    if (!removing) return;
    setBusy(removing.id);
    try {
      await apiBrowser.delete(`${base}/members/${removing.id}`);
      toast({ title: `Removed ${removing.name}`, description: 'They lose access immediately', tone: 'success' });
      setRemoving(null);
      router.refresh();
    } catch (e) {
      toast({ title: 'Could not remove the member', description: e instanceof Error ? e.message : undefined, tone: 'error' });
    } finally {
      setBusy(null);
    }
  };

  const resend = async (i: InviteDto) => {
    setBusy(i.id);
    try {
      // A reissue replaces the link and emails the new one; the old link stops working.
      await apiBrowser.post(`${base}/invitations/${i.id}/reissue`);
      toast({ title: 'Invitation resent', description: i.email, tone: 'success' });
      router.refresh();
    } catch (e) {
      toast({ title: 'Could not resend the invitation', description: e instanceof Error ? e.message : undefined, tone: 'error' });
    } finally {
      setBusy(null);
    }
  };

  const cancel = async (i: InviteDto) => {
    setBusy(i.id);
    try {
      await apiBrowser.post(`${base}/invitations/${i.id}/cancel`);
      toast({ title: 'Invitation cancelled', description: i.email, tone: 'success' });
      router.refresh();
    } catch (e) {
      toast({ title: 'Could not cancel the invitation', description: e instanceof Error ? e.message : undefined, tone: 'error' });
    } finally {
      setBusy(null);
    }
  };

  const menuFor = (m: MemberDto): MenuItem[] => [
    // Only the owner may change roles (API rule); admins can still remove.
    ...(d.isOwner ? (['admin', 'member', 'viewer'] as const).map<MenuItem>((r) => ({ label: ROLE_LABEL[r], onSelect: () => changeRole(m, r) })) : []),
    ...(d.isOwner ? (['separator'] as MenuItem[]) : []),
    { label: 'Remove from workspace', destructive: true, onSelect: () => setRemoving(m) },
  ];

  return (
    <div className={styles.grid}>
      <Card padded={false} className={styles.card}>
        <div className={styles.head}>
          Members · <span className={styles.count}>{members.length}</span>
        </div>
        {members.map((m) => {
          const you = m.userId === d.user.id;
          const editable = d.canInvite && !you && m.role !== 'owner';
          return (
            <div key={m.id} className={styles.row}>
              <Avatar initials={initials(m.name)} name={m.name} size={32} />
              <div className={styles.body}>
                <div className={styles.name}>
                  {m.name} {you && <span className={styles.you}>(you)</span>}
                </div>
                <div className={styles.email}>{m.email}</div>
              </div>
              {m.role === 'owner' ? (
                <Badge tone="brand">Owner</Badge>
              ) : editable ? (
                <Menu
                  trigger={
                    <button type="button" className={styles.roleBtn} disabled={busy === m.id}>
                      {ROLE_LABEL[m.role]}
                      <svg width="12" height="12" viewBox="0 0 16 16" fill="none" stroke="currentColor" strokeWidth="1.8" aria-hidden="true">
                        <path d="M4 6l4 4 4-4" />
                      </svg>
                    </button>
                  }
                  items={menuFor(m)}
                />
              ) : (
                <span className={styles.role}>{ROLE_LABEL[m.role]}</span>
              )}
            </div>
          );
        })}

        {invites.length > 0 && (
          <>
            <div className={styles.section}>Pending invitations</div>
            {invites.map((i) => (
              <div key={i.id} className={styles.row}>
                <span className={styles.ghost}>?</span>
                <div className={styles.body}>
                  <div className={styles.name}>{i.email}</div>
                  <div className={styles.email}>
                    Invited as {i.role} · {expiresIn(i.expiresAt)}
                  </div>
                </div>
                {d.canInvite && (
                  <>
                    <button type="button" className={styles.link} disabled={busy === i.id} onClick={() => resend(i)}>
                      Resend
                    </button>
                    <button type="button" className={`${styles.link} ${styles.linkDanger}`} disabled={busy === i.id} onClick={() => cancel(i)}>
                      Cancel
                    </button>
                  </>
                )}
              </div>
            ))}
          </>
        )}
      </Card>

      {d.canInvite && (
        <Card padded={false} className={styles.invite}>
          <div className={styles.title}>Invite someone</div>
          <Input
            aria-label="Email"
            type="email"
            value={email}
            onChange={(e) => setEmail(e.target.value)}
            placeholder="name@company.com"
            error={duplicate ? 'Already on the team or invited.' : undefined}
          />
          <Dropdown items={ROLES} value={role} onChange={(v) => setRole(v as InviteRole)} />
          <div className={styles.help}>{ROLE_HELP[role]}</div>
          <Button disabled={!canSend} loading={sending} onClick={invite}>
            Send invitation
          </Button>
        </Card>
      )}

      <Modal
        open={!!removing}
        onClose={() => setRemoving(null)}
        title={`Remove ${removing?.name ?? 'member'}?`}
        description="They lose access immediately. Their posts and accounts stay in the workspace."
        footer={
          <>
            <Button variant="secondary" onClick={() => setRemoving(null)}>
              Cancel
            </Button>
            <Button variant="danger" loading={!!removing && busy === removing.id} onClick={remove}>
              Remove
            </Button>
          </>
        }
      />
    </div>
  );
}
