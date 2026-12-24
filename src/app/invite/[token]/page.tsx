import { redirect } from 'next/navigation';

import AuthShell from '@/app/auth/AuthShell';
import InviteAcceptance, { type InvitationView } from '@/components/InviteAcceptance';
import type { ApiInvitationPreview, Resource } from '@/lib/api/contracts';
import { ApiError } from '@/lib/api/errors';
import { apiServer, getCurrentUser } from '@/lib/api/server';
import { platformKey } from '@/lib/platform-key';

// Force dynamic rendering (auth check requires request-time headers)
export const dynamic = 'force-dynamic';

interface InvitePageProps {
  params: Promise<{
    token: string;
  }>;
}

const DAY = 24 * 60 * 60 * 1000;

export default async function InvitePage({ params }: InvitePageProps) {
  const { token } = await params;
  // The preview needs a session, so sign in first and come back.
  const user = await getCurrentUser();
  if (!user) redirect(`/auth/sign-in?callbackUrl=/invite/${token}`);

  const preview = await fetchPreview(token);

  return (
    <AuthShell variant="invite">
      <InviteAcceptance token={token} invitation={preview ? toInvitationView(preview) : null} userEmail={user.email} />
    </AuthShell>
  );
}

async function fetchPreview(token: string): Promise<ApiInvitationPreview | null> {
  try {
    return (await apiServer<Resource<ApiInvitationPreview>>(`/api/v1/invitations/${encodeURIComponent(token)}`)).data;
  } catch (error) {
    if (error instanceof ApiError && error.status === 404) return null;
    throw error;
  }
}

function toInvitationView(preview: ApiInvitationPreview): InvitationView {
  const msLeft = Date.parse(preview.expires_at) - Date.now();

  return {
    email: preview.email,
    role: preview.role,
    workspaceName: preview.workspace_name,
    inviterName: preview.inviter_name,
    memberCount: preview.member_count,
    connectedPlatforms: [...new Set(preview.connected_platforms.map(platformKey))],
    status: preview.status as InvitationView['status'],
    expiresAt: preview.expires_at,
    expiresInDays: Math.max(0, Math.ceil(msLeft / DAY)),
    isExpired: msLeft <= 0,
  };
}
