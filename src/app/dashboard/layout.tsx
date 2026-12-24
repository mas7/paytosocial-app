import { WorkspaceProvider } from '@/contexts/WorkspaceContext';
import { fetchChannelList, fetchPlan, fetchPosts, fetchTemplates, fetchUnreadNotifications } from '@/lib/api/queries';
import { getDashboardContext } from '@/lib/dashboard-context';

import DashboardShell from './DashboardShell';
import { buildShellSession } from './shell-session';

export const dynamic = 'force-dynamic';

export default async function DashboardLayout({ children }: { children: React.ReactNode }) {
  const ctx = await getDashboardContext();
  const ws = ctx.workspace;

  const [postsPage, channelList, templates, notifications, plan] = await Promise.all([
    ws ? fetchPosts(ws.id) : null,
    ws ? fetchChannelList(ws.id) : null,
    ws ? fetchTemplates(ws.id) : [],
    fetchUnreadNotifications(),
    ws ? fetchPlan(ws.id) : null,
  ]);
  const billedTo = ctx.role !== 'owner' ? (plan?.owner?.email ?? null) : null;

  const shell = buildShellSession({
    accounts: channelList?.channels ?? [],
    unhealthyScheduledPosts: channelList?.unhealthy_scheduled_posts ?? { needs_reconnect: 0, lost_access: 0 },
    posts: postsPage?.posts ?? [],
    postsTotal: postsPage?.pagination.total ?? 0,
    templates,
    notifications,
    billedTo,
  });

  return (
    <WorkspaceProvider initialWorkspaces={ctx.workspaces} initialActiveWorkspace={ws}>
      <DashboardShell
        session={{
          ...shell,
          user: {
            id: ctx.user.id,
            name: ctx.user.name || ctx.user.email,
            email: ctx.user.email,
            image: ctx.user.image,
          },
          workspace: ws,
          workspaces: ctx.workspaces,
          role: ctx.role,
          trial: ctx.trial,
          subscribed: ctx.subscribed,
          plan: plan && {
            canPublish: plan.can_publish,
            blockedReason: plan.blocked_reason,
            ownerName: plan.owner?.name ?? null,
            ownerEmail: plan.owner?.email ?? null,
          },
          platformPermissions: ctx.platformPermissions,
          impersonator: ctx.impersonator,
        }}
      >
        {children}
      </DashboardShell>
    </WorkspaceProvider>
  );
}
