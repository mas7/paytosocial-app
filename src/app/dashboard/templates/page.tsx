import { redirect } from 'next/navigation';

import { fetchTemplates } from '@/lib/api/queries';
import { getDashboardContext, workspaceRequiredPath } from '@/lib/dashboard-context';
import { platformKey } from '@/lib/platform-key';

import PageHeader from '../PageHeader';
import TemplatesClient, { type TemplateCategory, type TemplateDto } from './TemplatesClient';

export const dynamic = 'force-dynamic';

export default async function TemplatesPage() {
  const ctx = await getDashboardContext();
  const ws = ctx.workspace;
  if (!ws) redirect(workspaceRequiredPath(ctx.platformPermissions));

  const rows = await fetchTemplates(ws.id);
  const templates: TemplateDto[] = rows.map((t) => ({
    id: t.id,
    name: t.name,
    description: t.description,
    content: t.content,
    category: (t.category ?? 'other') as TemplateCategory,
    platforms: (t.platforms ?? []).map(platformKey),
    tags: t.tags ?? [],
    createdBy: t.created_by,
    createdAt: t.created_at,
  }));

  return (
    <>
      <PageHeader title="Templates" subline={`${templates.length} template${templates.length === 1 ? '' : 's'}`} />
      <TemplatesClient templates={templates} />
    </>
  );
}
