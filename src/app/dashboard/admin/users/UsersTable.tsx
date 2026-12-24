'use client';

import { useState } from 'react';

import { useMounted } from '@/app/dashboard/calendar/CalendarClient';
import { Badge, Button, type Column, DataTable, Skeleton, useToast } from '@/components/ds';
import { apiBrowser } from '@/lib/api/browser';
import { ApiError } from '@/lib/api/errors';

import styles from './users.module.css';

export interface PlatformUser {
  id: string;
  name: string | null;
  email: string;
  emailVerified: boolean;
  /** Null for accounts that never had a trial (staff). */
  trialEndsAt: string | null;
  createdAt: string;
}

const date = new Intl.DateTimeFormat('en-US', {
  month: 'short',
  day: 'numeric',
  year: 'numeric',
});

const columns: Column<PlatformUser>[] = [
  {
    key: 'user',
    label: 'User',
    width: '1.5fr',
    sortValue: (user) => user.name ?? user.email,
    render: (user) => (
      <span className={styles.user}>
        <strong>{user.name || 'Unnamed user'}</strong>
        <span>{user.email}</span>
      </span>
    ),
  },
  {
    key: 'status',
    label: 'Email',
    width: '0.7fr',
    sortValue: (user) => Number(user.emailVerified),
    render: (user) => (
      <Badge tone={user.emailVerified ? 'success' : 'warning'}>
        {user.emailVerified ? 'Verified' : 'Unverified'}
      </Badge>
    ),
  },
  {
    key: 'trial',
    label: 'Trial',
    width: '0.8fr',
    sortValue: (user) => (user.trialEndsAt ? Date.parse(user.trialEndsAt) : 0),
    render: (user) => {
      if (!user.trialEndsAt) return <Badge>No trial</Badge>;
      const daysLeft = Math.ceil((Date.parse(user.trialEndsAt) - Date.now()) / 864e5);
      return daysLeft > 0 ? (
        <span className={styles.number}>
          {daysLeft} day{daysLeft === 1 ? '' : 's'} left
        </span>
      ) : (
        <Badge>Trial ended</Badge>
      );
    },
  },
  {
    key: 'joined',
    label: 'Joined',
    width: '0.8fr',
    sortValue: (user) => Date.parse(user.createdAt),
    render: (user) => <span className={styles.date}>{date.format(new Date(user.createdAt))}</span>,
  },
];

/**
 * The platform user directory. Admins with `platform.users.impersonate` can sign in as any other user; the
 * full reload after that makes the server components read `/me` as that user.
 */
export default function UsersTable({
  users,
  viewerId,
  canImpersonate,
  navigate = (url) => window.location.assign(url),
}: {
  users: PlatformUser[];
  viewerId: string;
  canImpersonate: boolean;
  /** Tests replace it; jsdom can't navigate. */
  navigate?: (url: string) => void;
}) {
  // Trial days and dates follow the browser's clock and zone, which the server can't know.
  const mounted = useMounted();
  const toast = useToast();
  const [busy, setBusy] = useState<string | null>(null);

  const impersonate = async (user: PlatformUser) => {
    setBusy(user.id);
    try {
      await apiBrowser.post(`/api/v1/admin/users/${user.id}/impersonate`);
      navigate('/dashboard');
    } catch (e) {
      toast({
        title: `Couldn't impersonate ${user.email}`,
        description: e instanceof ApiError ? e.message : 'Try again.',
        tone: 'error',
      });
      setBusy(null);
    }
  };

  const actions: Column<PlatformUser> = {
    key: 'actions',
    label: 'Actions',
    width: '0.8fr',
    align: 'right',
    render: (user) =>
      user.id === viewerId ? null : (
        <Button
          size="sm"
          variant="secondary"
          aria-label={`Impersonate ${user.email}`}
          loading={busy === user.id}
          disabled={busy !== null}
          onClick={() => void impersonate(user)}
        >
          Impersonate
        </Button>
      ),
  };

  if (!mounted) return <Skeleton height={320} radius={8} />;

  return (
    <DataTable
      columns={canImpersonate ? [...columns, actions] : columns}
      rows={users}
      rowKey={(user) => user.id}
      total={users.length}
      itemLabel="users"
      pageSize={25}
      pageSizes={[25, 50, 100]}
      initialSort={{ key: 'joined', dir: 'desc' }}
      emptyTitle="No users yet"
      emptyBody="New signups will appear here."
    />
  );
}
