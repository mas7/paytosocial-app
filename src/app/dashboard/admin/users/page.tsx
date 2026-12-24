import type { Metadata } from 'next';
import { redirect } from 'next/navigation';

import { apiServer } from '@/lib/api/server';
import { getDashboardContext } from '@/lib/dashboard-context';

import PageHeader from '../../PageHeader';
import UsersTable, { type PlatformUser } from './UsersTable';

export const metadata: Metadata = { title: 'Platform users - PayToSocial' };
export const dynamic = 'force-dynamic';

interface PlatformUserRow {
  id: string;
  name: string | null;
  email: string;
  email_verified: boolean;
  trial_ends_at: string | null;
  created_at: string;
}

const PER_PAGE = 100;

export default async function PlatformUsersPage() {
  const { user, platformPermissions } = await getDashboardContext();
  if (!platformPermissions.includes('platform.users.view')) redirect('/dashboard');

  const { data, meta } = await apiServer<{ data: PlatformUserRow[]; meta: { total: number } }>(`/api/v1/admin/users?per_page=${PER_PAGE}`);
  const users: PlatformUser[] = data.map((row) => ({
    id: row.id,
    name: row.name,
    email: row.email,
    emailVerified: row.email_verified,
    trialEndsAt: row.trial_ends_at,
    createdAt: row.created_at,
  }));
  const shown = meta.total > users.length ? `latest ${users.length} of ${meta.total} users` : `${users.length} signed-up user${users.length === 1 ? '' : 's'}`;

  return (
    <>
      <PageHeader title="Platform users" subline={shown} />
      <UsersTable users={users} viewerId={user.id} canImpersonate={platformPermissions.includes('platform.users.impersonate')} />
    </>
  );
}
