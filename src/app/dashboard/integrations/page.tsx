import { redirect } from 'next/navigation';

import type { Resource } from '@/lib/api/contracts';
import { apiServer } from '@/lib/api/server';
import { getDashboardContext, workspaceRequiredPath } from '@/lib/dashboard-context';

import PageHeader from '../PageHeader';
import IntegrationsClient, { type ApiKeyDto, type WebhookDto } from './IntegrationsClient';

export const dynamic = 'force-dynamic';

interface ApiKeyRow {
  id: string;
  name: string;
  key_prefix: string;
  status: ApiKeyDto['status'];
  last_used_at: string | null;
  created_at: string;
}

interface WebhookRow {
  id: string;
  url: string;
  events: string[];
  status: WebhookDto['status'];
  last_success_at: string | null;
  last_failure_at: string | null;
}

export default async function IntegrationsPage() {
  const ctx = await getDashboardContext();
  const ws = ctx.workspace;
  if (!ws) redirect(workspaceRequiredPath(ctx.platformPermissions));
  if (ctx.role !== 'owner' && ctx.role !== 'admin') redirect('/dashboard');

  const base = `/api/v1/workspaces/${ws.id}`;
  const [keyRows, hookRows] = await Promise.all([
    apiServer<Resource<ApiKeyRow[]>>(`${base}/api-keys`),
    apiServer<Resource<{ webhooks: WebhookRow[] }>>(`${base}/webhooks`),
  ]);

  const keys: ApiKeyDto[] = keyRows.data.map((k) => ({
    id: k.id,
    name: k.name,
    prefix: k.key_prefix,
    status: k.status,
    lastUsedAt: k.last_used_at,
    createdAt: k.created_at,
  }));

  const webhooks: WebhookDto[] = hookRows.data.webhooks.map((w) => ({
    id: w.id,
    url: w.url,
    events: w.events.length,
    status: w.status,
    lastSuccessAt: w.last_success_at,
    lastFailureAt: w.last_failure_at,
  }));

  return (
    <>
      <PageHeader title="Integrations" subline="REST at /api/v1 · keys are shown once" />
      <IntegrationsClient keys={keys} webhooks={webhooks} workspaceId={ws.id} />
    </>
  );
}
