import type { Metadata } from 'next';
import { redirect } from 'next/navigation';

import { apiServer } from '@/lib/api/server';
import { getDashboardContext } from '@/lib/dashboard-context';

import PageHeader from '../../PageHeader';
import PlatformsClient, { type PlatformSwitch } from './PlatformsClient';

export const metadata: Metadata = { title: 'Networks - PayToSocial' };
export const dynamic = 'force-dynamic';

export default async function PlatformsPage() {
  const { platformPermissions } = await getDashboardContext();
  if (!platformPermissions.includes('platform.settings.manage')) redirect('/dashboard');

  const { data } = await apiServer<{ data: { platforms: PlatformSwitch[] } }>(
    '/api/v1/admin/platforms'
  );

  return (
    <>
      <PageHeader title="Networks" subline="Switch social networks on or off for every workspace" />
      <PlatformsClient platforms={data.platforms} />
    </>
  );
}
