import type { Metadata } from 'next';
import { redirect } from 'next/navigation';

import { apiServer } from '@/lib/api/server';
import { getDashboardContext } from '@/lib/dashboard-context';

import PageHeader from '../../PageHeader';
import OperationsClient, { type FailedJob, type SystemHealth } from './OperationsClient';

export const metadata: Metadata = { title: 'Operations - PayToSocial' };
export const dynamic = 'force-dynamic';

export default async function OperationsPage() {
  const { platformPermissions } = await getDashboardContext();
  if (!platformPermissions.includes('platform.operations.view')) redirect('/dashboard');

  const [health, failed] = await Promise.all([
    apiServer<{ data: SystemHealth }>('/api/v1/admin/operations/health'),
    apiServer<{ data: { failed_jobs: FailedJob[] } }>('/api/v1/admin/operations/failed-jobs'),
  ]);

  return (
    <>
      <PageHeader title="Operations" subline="Platform health, queues, failed jobs and scheduled tasks" />
      <OperationsClient
        health={health.data}
        failedJobs={failed.data.failed_jobs}
        canRun={platformPermissions.includes('platform.operations.run')}
      />
    </>
  );
}
