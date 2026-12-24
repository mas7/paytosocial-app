import { redirect } from 'next/navigation';

import { fetchPreferences } from '@/lib/api/queries';
import { getDashboardContext, workspaceRequiredPath } from '@/lib/dashboard-context';

import PageHeader from '../PageHeader';
import SettingsClient, { type PrefsDto } from './SettingsClient';

export const dynamic = 'force-dynamic';

export default async function SettingsPage() {
  const ctx = await getDashboardContext();
  const ws = ctx.workspace;
  if (!ws) redirect(workspaceRequiredPath(ctx.platformPermissions));

  const prefs = await fetchPreferences();
  const profile: PrefsDto = {
    displayName: ctx.user.name ?? '',
    timezone: prefs.timezone,
    dateFormat: prefs.date_format,
    emailNotifications: prefs.email_notifications,
    postReminders: prefs.post_reminders,
    weeklyReports: prefs.weekly_reports,
  };

  return (
    <>
      <PageHeader title="Settings" subline="Workspace name, slug and danger zone" />
      <SettingsClient workspace={{ id: ws.id, name: ws.name, slug: ws.slug }} profile={profile} />
    </>
  );
}
