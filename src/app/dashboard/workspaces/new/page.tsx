import { redirect } from 'next/navigation';

import { getDashboardContext, workspaceRequiredPath } from '@/lib/dashboard-context';

import PageHeader from '../../PageHeader';
import NewWorkspaceClient from './NewWorkspaceClient';

export const dynamic = 'force-dynamic';

export default async function NewWorkspacePage({ searchParams }: { searchParams: Promise<{ reason?: string }> }) {
  const [ctx, { reason }] = await Promise.all([getDashboardContext(), searchParams]);
  // Staff accounts never own workspaces; they get their staff pages instead.
  const staffHome = workspaceRequiredPath(ctx.platformPermissions);
  if (!ctx.workspace && staffHome !== '/dashboard/workspaces/new') redirect(staffHome);
  return (
    <>
      <PageHeader title="New workspace" subline="One per client. Its accounts, posts, team and billing stay separate." />
      <NewWorkspaceClient noWorkspace={reason === 'no_workspace' || !ctx.workspace} />
    </>
  );
}
