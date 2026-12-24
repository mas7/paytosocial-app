'use client';

import { useState } from 'react';

import { useRouter } from 'next/navigation';

import styles from '@/app/auth/auth.module.css';
import {
  AvatarStack,
  Badge,
  Button,
  Card,
  InlineAlert,
  KeyValueList,
  PlatformIcon,
} from '@/components/ds';
import type { PlatformKey } from '@/components/sections/hero-plan/platforms';
import { apiBrowser } from '@/lib/api/browser';
import type { Resource, Workspace } from '@/lib/api/contracts';
import { ApiError } from '@/lib/api/errors';

export interface InvitationView {
  email: string;
  role: string;
  workspaceName: string;
  inviterName: string;
  memberCount: number;
  connectedPlatforms: readonly PlatformKey[];
  status: 'pending' | 'accepted' | 'expired' | 'cancelled';
  expiresAt: string;
  expiresInDays: number;
  isExpired: boolean;
}

interface InviteAcceptanceProps {
  token: string;
  invitation: InvitationView | null;
  userEmail?: string;
}

const initials = (name: string) =>
  name
    .split(/\s+/)
    .map((part) => part[0])
    .join('')
    .slice(0, 2)
    .toUpperCase();

const roleCopy = (role: string) => {
  if (role === 'admin') return 'Admins manage people, accounts, templates and every post.';
  if (role === 'viewer') return 'Viewers can review posts, calendars, accounts and analytics.';
  return 'Members create and schedule posts, connect accounts and use templates.';
};

function ClosedInvitation({ title, message }: { title: string; message: string }) {
  return (
    <div className={styles.card}>
      <div className={styles.header}>
        <h1 className={styles.title}>{title}</h1>
        <p className={styles.subtitle}>{message}</p>
      </div>
      <Button href="/dashboard">Go to dashboard</Button>
    </div>
  );
}

export default function InviteAcceptance({ token, invitation, userEmail }: InviteAcceptanceProps) {
  const router = useRouter();
  const [isAccepting, setIsAccepting] = useState(false);
  const [error, setError] = useState('');

  if (!invitation) {
    return (
      <ClosedInvitation
        title="Invitation not found."
        message="This invitation link is invalid or no longer exists. Ask the workspace owner for a new one."
      />
    );
  }

  if (invitation.status === 'accepted') {
    return (
      <ClosedInvitation
        title="Invitation already accepted."
        message={`You’ve already joined ${invitation.workspaceName}.`}
      />
    );
  }

  if (invitation.isExpired || invitation.status === 'expired') {
    return (
      <ClosedInvitation
        title="Invitation expired."
        message={`Ask the owner of ${invitation.workspaceName} to send you a new invitation.`}
      />
    );
  }

  if (invitation.status === 'cancelled') {
    return (
      <ClosedInvitation
        title="Invitation cancelled."
        message={`This invitation to ${invitation.workspaceName} was cancelled by the workspace owner.`}
      />
    );
  }

  const handleAccept = async () => {
    if (isAccepting) return;
    setIsAccepting(true);
    setError('');

    try {
      const { data } = await apiBrowser.post<Resource<Workspace>>('/api/v1/invitations/accept', { token });
      // Open the dashboard on the workspace just joined.
      document.cookie = `activeWorkspaceId=${data.id}; path=/; max-age=${60 * 60 * 24 * 365}; SameSite=Lax`;
      router.push('/dashboard?success=workspace-joined');
    } catch (err) {
      setError(err instanceof ApiError ? err.message : 'Failed to accept invitation');
    } finally {
      setIsAccepting(false);
    }
  };

  const emailMismatch = !!userEmail && userEmail.trim().toLowerCase() !== invitation.email.trim().toLowerCase();
  const role = invitation.role[0].toUpperCase() + invitation.role.slice(1);

  return (
    <div className={styles.card}>
      <AvatarStack
        size={40}
        avatars={[
          { initials: initials(invitation.inviterName), name: invitation.inviterName },
          { initials: initials(invitation.workspaceName), name: invitation.workspaceName },
        ]}
      />
      <div className={styles.header}>
        <h1 className={`${styles.title} ${styles.inviteTitle}`}>
          <span>{invitation.inviterName}</span> invited you to {invitation.workspaceName} as{' '}
          <Badge tone="brand">{role}</Badge>
        </h1>
        <p className={styles.subtitle}>
          {roleCopy(invitation.role)} Billing stays with {invitation.inviterName.split(' ')[0]}.
        </p>
      </div>

      <Card>
        <KeyValueList
          rows={[
            {
              key: 'workspace',
              label: 'Workspace',
              value: `${invitation.workspaceName} · ${invitation.memberCount} ${invitation.memberCount === 1 ? 'person' : 'people'}`,
            },
            {
              key: 'connected',
              label: 'Connected',
              value: invitation.connectedPlatforms.length ? (
                <span className={styles.invitePlatforms}>
                  {invitation.connectedPlatforms.map((platform) => (
                    <PlatformIcon key={platform} platform={platform} size={20} />
                  ))}
                </span>
              ) : (
                'None yet'
              ),
            },
            {
              key: 'email',
              label: 'Invitation sent to',
              value: invitation.email,
              mono: true,
            },
          ]}
        />
      </Card>

      {emailMismatch && (
        <InlineAlert tone="warning">
          This invitation was sent to <b>{invitation.email}</b>, but you’re signed in as{' '}
          <b>{userEmail}</b>. Sign in as {invitation.email} to accept it.
        </InlineAlert>
      )}
      {error && <InlineAlert tone="danger">{error}</InlineAlert>}

      <div className={styles.inviteActions}>
        <Button
          variant="secondary"
          disabled={isAccepting}
          onClick={() => router.push('/dashboard')}
        >
          Decline
        </Button>
        <Button loading={isAccepting} disabled={emailMismatch} onClick={handleAccept}>
          {isAccepting ? 'Accepting invitation' : 'Accept invitation'}
        </Button>
      </div>
      <div className={styles.legal}>
        It expires in {invitation.expiresInDays} {invitation.expiresInDays === 1 ? 'day' : 'days'}.
        Declining only takes you back; it does not change the owner’s invitation.
      </div>
    </div>
  );
}
