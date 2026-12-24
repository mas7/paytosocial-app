'use client';

import { useState } from 'react';

import { useRouter } from 'next/navigation';

import { Button, Card, Dropdown, Input, Modal, TimezoneSelect, Toggle, useToast } from '@/components/ds';
import { useWorkspace } from '@/contexts/WorkspaceContext';
import { apiBrowser } from '@/lib/api/browser';
import type { Resource, Workspace } from '@/lib/api/contracts';
import { ApiError } from '@/lib/api/errors';
import { authClient } from '@/lib/auth-client';

import { useDashboard } from '../DashboardContext';
import styles from './settings.module.css';
import YourDataCard from './YourDataCard';

export interface PrefsDto {
  displayName: string;
  timezone: string;
  dateFormat: string;
  emailNotifications: boolean;
  postReminders: boolean;
  weeklyReports: boolean;
}

const DATE_FORMATS = [
  { value: 'MM/DD/YYYY', label: 'MM/DD/YYYY', sub: '12/31/2026' },
  { value: 'DD/MM/YYYY', label: 'DD/MM/YYYY', sub: '31/12/2026' },
  { value: 'YYYY-MM-DD', label: 'YYYY-MM-DD', sub: '2026-12-31' },
];

const STRENGTH = ['Use 8+ characters with a number or symbol', 'Weak — add length and a symbol', 'Fair — add a capital or number', 'Good', 'Strong'];
const STRENGTH_CLS = ['', styles.pwWeak, styles.pwFair, styles.pwGood, styles.pwGood];

function score(pw: string) {
  if (!pw) return 0;
  return Math.min(4, Number(pw.length >= 8) + Number(/[A-Z]/.test(pw)) + Number(/\d/.test(pw)) + Number(/[^\w]/.test(pw)));
}

const errorMessage = (e: unknown) => (e instanceof ApiError ? (e.firstFieldError() ?? e.message) : undefined);

export default function SettingsClient({ workspace, profile }: { workspace: { id: string; name: string; slug: string }; profile: PrefsDto }) {
  const d = useDashboard();
  const router = useRouter();
  const toast = useToast();
  const { activeWorkspace, userWorkspaces, setActiveWorkspace, setUserWorkspaces } = useWorkspace();
  const canEdit = d.can('edit_settings');

  // workspace
  const [name, setName] = useState(workspace.name);
  const [slug, setSlug] = useState(workspace.slug);
  const [slugErr, setSlugErr] = useState<string | null>(null);
  const [savingWs, setSavingWs] = useState(false);
  const wsDirty = name.trim() !== workspace.name || slug !== workspace.slug;

  // security
  const [showPw, setShowPw] = useState(false);
  const [pwCur, setPwCur] = useState('');
  const [pwNew, setPwNew] = useState('');
  const [pwErr, setPwErr] = useState<string | null>(null);
  const [savingPw, setSavingPw] = useState(false);
  const pwScore = score(pwNew);
  const pwOk = pwScore >= 3 && pwCur.length > 0;

  // profile & preferences
  const [prefs, setPrefs] = useState(profile);
  const [savingPrefs, setSavingPrefs] = useState(false);
  const prefsDirty = JSON.stringify(prefs) !== JSON.stringify(profile);
  const patch = (p: Partial<PrefsDto>) => setPrefs((cur) => ({ ...cur, ...p }));

  // danger
  const [delOpen, setDelOpen] = useState(false);
  const [confirm, setConfirm] = useState('');
  const [deleting, setDeleting] = useState(false);

  const saveWorkspace = async () => {
    setSavingWs(true);
    setSlugErr(null);
    try {
      const { data } = await apiBrowser.patch<Resource<Workspace>>(`/api/v1/workspaces/${workspace.id}`, { name: name.trim(), slug });
      const next = { name: data.name, slug: data.slug };
      if (activeWorkspace?.id === workspace.id) setActiveWorkspace({ ...activeWorkspace, ...next });
      setUserWorkspaces(userWorkspaces.map((w) => (w.id === workspace.id ? { ...w, ...next } : w)));
      toast({ title: 'Workspace saved', description: next.name, tone: 'success' });
      router.refresh();
    } catch (e) {
      const slugError = e instanceof ApiError ? e.fieldErrors.slug?.[0] : undefined;
      if (slugError) setSlugErr(slugError);
      else toast({ title: 'Could not save the workspace', description: errorMessage(e), tone: 'error' });
    } finally {
      setSavingWs(false);
    }
  };

  const savePassword = async () => {
    setSavingPw(true);
    setPwErr(null);
    const { error } = await authClient.changePassword({ currentPassword: pwCur, newPassword: pwNew, revokeOtherSessions: true });
    setSavingPw(false);
    if (error) {
      setPwErr(error.fieldErrors.current_password ? 'Current password is wrong.' : error.message);
      return;
    }
    setPwCur('');
    setPwNew('');
    toast({ title: 'Password updated', description: 'Other sessions were signed out', tone: 'success' });
  };

  const savePrefs = async () => {
    setSavingPrefs(true);
    try {
      const { displayName } = prefs;
      await Promise.all([
        // Fortify updates name and email together; the email stays as it is.
        displayName !== profile.displayName ? apiBrowser.put('/user/profile-information', { name: displayName.trim(), email: d.user.email }) : null,
        apiBrowser.patch('/api/v1/me/preferences', {
          timezone: prefs.timezone,
          date_format: prefs.dateFormat,
          email_notifications: prefs.emailNotifications,
          post_reminders: prefs.postReminders,
          weekly_reports: prefs.weeklyReports,
        }),
      ]);
      toast({ title: 'Preferences saved', tone: 'success' });
      router.refresh();
    } catch (e) {
      toast({ title: 'Could not save your preferences', description: errorMessage(e), tone: 'error' });
    } finally {
      setSavingPrefs(false);
    }
  };

  const deleteWorkspace = async () => {
    setDeleting(true);
    try {
      await apiBrowser.delete(`/api/v1/workspaces/${workspace.id}`);
      setUserWorkspaces(userWorkspaces.filter((w) => w.id !== workspace.id));
      setActiveWorkspace(null);
      toast({ title: 'Workspace deleted', description: workspace.name, tone: 'success' });
      router.push('/dashboard');
      router.refresh();
    } catch (e) {
      toast({ title: 'Could not delete the workspace', description: errorMessage(e), tone: 'error' });
      setDeleting(false);
    }
  };

  return (
    <div className={styles.col}>
      <Card className={styles.card}>
        <div className={styles.title}>Workspace</div>
        <Input label="Name" value={name} onChange={(e) => setName(e.target.value)} disabled={!canEdit} maxLength={100} />
        <Input
          label="Slug"
          prefix="paytosocial.com/"
          mono
          value={slug}
          onChange={(e) => setSlug(e.target.value.toLowerCase().replace(/[^a-z0-9-]/g, ''))}
          disabled={!canEdit}
          maxLength={50}
          error={slugErr}
        />
        {canEdit && (
          <div className={styles.actions}>
            <Button disabled={!wsDirty || !name.trim() || !slug} loading={savingWs} onClick={saveWorkspace}>
              Save changes
            </Button>
            <span className={styles.hint}>{wsDirty ? 'Unsaved changes' : 'No unsaved changes'}</span>
          </div>
        )}
      </Card>

      <Card className={styles.card}>
        <div className={styles.title}>Security</div>
        <label className={styles.field}>
          <span className={styles.label}>Current password</span>
          <span className={`${styles.pwWrap} ${pwErr ? styles.pwInvalid : ''}`}>
            <input type={showPw ? 'text' : 'password'} value={pwCur} onChange={(e) => setPwCur(e.target.value)} placeholder="••••••••••" className={`${styles.pwInput} ${showPw ? styles.mono : ''}`} autoComplete="current-password" />
            <button type="button" className={styles.pwToggle} onClick={() => setShowPw((s) => !s)}>
              {showPw ? 'Hide' : 'Show'}
            </button>
          </span>
          {pwErr && <span className={styles.err}>{pwErr}</span>}
        </label>
        <label className={styles.field}>
          <span className={styles.label}>New password</span>
          <input type={showPw ? 'text' : 'password'} value={pwNew} onChange={(e) => setPwNew(e.target.value)} placeholder="At least 8 characters" className={`${styles.pwInput} ${styles.pwSolo} ${showPw ? styles.mono : ''}`} autoComplete="new-password" />
          <span className={styles.bars} aria-hidden="true">
            {[1, 2, 3, 4].map((n) => (
              <span key={n} className={`${styles.bar} ${n <= pwScore ? STRENGTH_CLS[pwScore] : ''}`} />
            ))}
          </span>
          <span className={`${styles.hint} ${pwNew ? STRENGTH_CLS[pwScore] : ''}`}>{STRENGTH[pwScore]}</span>
        </label>
        <Button className={styles.self} disabled={!pwOk} loading={savingPw} onClick={savePassword}>
          Update password
        </Button>
      </Card>

      <Card className={styles.card}>
        <div className={styles.title}>Profile &amp; preferences</div>
        <Input label="Display name" value={prefs.displayName} onChange={(e) => patch({ displayName: e.target.value })} placeholder="Your name" maxLength={100} />
        <div className={styles.field}>
          <span className={styles.label}>Time zone</span>
          <TimezoneSelect value={prefs.timezone} onChange={(tz) => patch({ timezone: tz })} />
        </div>
        <Dropdown label="Date format" items={DATE_FORMATS} value={prefs.dateFormat} onChange={(v) => patch({ dateFormat: v })} />
        <div className={styles.toggles}>
          <Toggle checked={prefs.emailNotifications} onChange={(v) => patch({ emailNotifications: v })}>
            <span className={styles.toggleText}>
              Email notifications <span className={styles.hint}>Failed posts and account problems</span>
            </span>
          </Toggle>
          <Toggle checked={prefs.postReminders} onChange={(v) => patch({ postReminders: v })}>
            <span className={styles.toggleText}>
              Post reminders <span className={styles.hint}>A heads-up before scheduled posts go out</span>
            </span>
          </Toggle>
          <Toggle checked={prefs.weeklyReports} onChange={(v) => patch({ weeklyReports: v })}>
            <span className={styles.toggleText}>
              Weekly reports <span className={styles.hint}>Monday summary of published posts and spend</span>
            </span>
          </Toggle>
        </div>
        <div className={styles.actions}>
          <Button disabled={!prefsDirty} loading={savingPrefs} onClick={savePrefs}>
            Save preferences
          </Button>
          <span className={styles.hint}>{prefsDirty ? 'Unsaved changes' : 'No unsaved changes'}</span>
        </div>
      </Card>

      <YourDataCard />

      {d.isOwner && (
        <Card className={`${styles.card} ${styles.danger}`}>
          <div className={`${styles.title} ${styles.dangerTitle}`}>Danger zone</div>
          <div className={styles.copy}>Deleting the workspace removes its accounts, posts, templates, keys and members. Scheduled posts are cancelled and nothing further is charged.</div>
          <Button variant="danger" size="sm" className={styles.self} onClick={() => setDelOpen(true)}>
            Delete workspace
          </Button>
        </Card>
      )}

      <Modal
        open={delOpen}
        onClose={() => {
          setDelOpen(false);
          setConfirm('');
        }}
        title={`Delete ${workspace.name}?`}
        description="Accounts, posts, templates, keys and members go with it. Nothing further is charged."
        footer={
          <>
            <Button
              variant="secondary"
              onClick={() => {
                setDelOpen(false);
                setConfirm('');
              }}
            >
              Cancel
            </Button>
            <Button variant="danger" disabled={confirm !== workspace.name} loading={deleting} onClick={deleteWorkspace}>
              Delete workspace
            </Button>
          </>
        }
      >
        <Input label={`Type ${workspace.name} to confirm`} value={confirm} onChange={(e) => setConfirm(e.target.value)} placeholder={workspace.name} autoFocus />
      </Modal>
    </div>
  );
}
