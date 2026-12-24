import { redirect } from 'next/navigation';

import { fetchTeam } from '@/lib/api/queries';
import { getDashboardContext, workspaceRequiredPath } from '@/lib/dashboard-context';

import PageHeader from '../../PageHeader';
import TeamClient, { type InviteDto, type MemberDto } from './TeamClient';

export const dynamic = 'force-dynamic';

export default async function TeamPage() {
  const ctx = await getDashboardContext();
  const ws = ctx.workspace;
  if (!ws) redirect(workspaceRequiredPath(ctx.platformPermissions));

  const team = await fetchTeam(ws.id);

  const members: MemberDto[] = team.members.map((m) => ({
    id: m.id,
    userId: m.user_id,
    name: m.name || m.email,
    email: m.email,
    role: m.role,
  }));
  // Owner pinned first, then by name.
  members.sort((a, b) => Number(b.role === 'owner') - Number(a.role === 'owner') || a.name.localeCompare(b.name));

  const invites: InviteDto[] = team.invitations.flatMap((i) =>
    i.role === 'owner' ? [] : [{ id: i.id, email: i.email, role: i.role, expiresAt: i.expires_at }]
  );

  return (
    <>
      <PageHeader title="Team" subline={`${members.length} ${members.length === 1 ? 'person' : 'people'} · ${invites.length} pending`} />
      <TeamClient members={members} invites={invites} workspaceId={ws.id} />
    </>
  );
}
