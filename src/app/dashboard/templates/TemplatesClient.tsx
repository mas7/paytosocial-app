'use client';

import { useState } from 'react';

import { useRouter } from 'next/navigation';

import { Badge, Button, Dropdown, EmptyState, Input, Menu, Modal, PlatformIcon, Textarea, useToast } from '@/components/ds';
import TagInput from '@/components/ds/forms/TagInput';
import { PLATFORM_NAMES, type PlatformKey, platformLogo } from '@/components/sections/hero-plan/platforms';
import { apiBrowser } from '@/lib/api/browser';
import { ApiError } from '@/lib/api/errors';
import { PLATFORM_KEYS, SOCIAL_PLATFORM } from '@/lib/platform-key';

import { useDashboard } from '../DashboardContext';
import styles from './templates.module.css';

export type TemplateCategory = 'promotional' | 'engagement' | 'announcement' | 'educational' | 'other';

export interface TemplateDto {
  id: string;
  name: string;
  description: string | null;
  content: string;
  category: TemplateCategory;
  platforms: PlatformKey[];
  tags: string[];
  createdBy: string | null;
  createdAt: string;
}

const CATEGORIES: TemplateCategory[] = ['promotional', 'engagement', 'announcement', 'educational', 'other'];
const cap = (s: string) => s[0].toUpperCase() + s.slice(1);

interface Draft {
  id?: string;
  name: string;
  content: string;
  category: TemplateCategory;
  platforms: PlatformKey[];
  tags: string[];
}

const EMPTY: Draft = { name: '', content: '', category: 'promotional', platforms: [], tags: [] };

export default function TemplatesClient({ templates }: { templates: TemplateDto[] }) {
  const { canPost, isOwner, isAdmin, user, workspace } = useDashboard();
  const toast = useToast();
  const router = useRouter();

  const [cat, setCat] = useState<'All' | TemplateCategory>('All');
  const [draft, setDraft] = useState<Draft | null>(null);
  const [saving, setSaving] = useState(false);
  const [del, setDel] = useState<TemplateDto | null>(null);
  const [deleting, setDeleting] = useState(false);

  const base = `/api/v1/workspaces/${workspace?.id}`;
  const present = CATEGORIES.filter((c) => templates.some((t) => t.category === c));
  const list = cat === 'All' ? templates : templates.filter((t) => t.category === cat);

  const use = (t: TemplateDto) => {
    // Only counts usage; opening the composer does not wait for it.
    void apiBrowser.post(`${base}/templates/${t.id}/use`).catch(() => null);
    router.push(`/dashboard/posts/new?template=${t.id}`);
  };

  const save = async () => {
    if (!draft) return;
    setSaving(true);
    const body = {
      name: draft.name.trim(),
      content: draft.content.trim(),
      media_placeholders: 0,
      category: draft.category,
      platforms: draft.platforms.map((k) => SOCIAL_PLATFORM[k]),
      tags: draft.tags,
    };
    const failure = await (draft.id ? apiBrowser.patch(`${base}/templates/${draft.id}`, body) : apiBrowser.post(`${base}/templates`, body)).then(
      () => null,
      (e: unknown) => e
    );
    setSaving(false);
    if (!failure) {
      toast({ title: draft.id ? `Saved “${draft.name.trim()}”` : `Created “${draft.name.trim()}”`, tone: 'success' });
      setDraft(null);
      router.refresh();
    } else {
      toast({
        title: draft.id ? "Couldn't save the template" : "Couldn't create the template",
        description: failure instanceof ApiError && failure.status !== 0 ? (failure.firstFieldError() ?? failure.message) : 'Please try again.',
        tone: 'error',
      });
    }
  };

  const confirmDelete = async () => {
    if (!del) return;
    setDeleting(true);
    const ok = await apiBrowser.delete(`${base}/templates/${del.id}`).then(
      () => true,
      () => false
    );
    setDeleting(false);
    if (ok) {
      toast({ title: `Deleted “${del.name}”`, tone: 'success' });
      setDel(null);
      router.refresh();
    } else {
      toast({ title: "Couldn't delete the template", description: 'Please try again.', tone: 'error' });
    }
  };

  const canSave = !!draft && draft.name.trim().length > 0 && draft.content.trim().length > 0;

  return (
    <>
      <div className={styles.toolbar}>
        {(['All', ...present] as const).map((c) => (
          <button key={c} type="button" className={`${styles.pill} ${cat === c ? styles.pillOn : ''}`} onClick={() => setCat(c)}>
            {c === 'All' ? 'All' : cap(c)}
          </button>
        ))}
        {canPost && (
          <Button id="new-template" className={styles.newBtn} onClick={() => setDraft(EMPTY)}>
            New template
          </Button>
        )}
      </div>

      {list.length === 0 ? (
        <EmptyState
          title={cat === 'All' ? 'No templates yet' : `No ${cat} templates`}
          description={
            cat === 'All'
              ? 'Save a post you reuse — a launch announcement, a weekly tip — and fill in the blanks next time.'
              : 'Try another category.'
          }
          actions={canPost && cat === 'All' ? <Button onClick={() => setDraft(EMPTY)}>New template</Button> : undefined}
        />
      ) : (
        <div className={styles.grid}>
          {list.map((t) => {
            const mine = t.createdBy === user.id;
            const canDelete = canPost && (mine || isOwner || isAdmin);
            return (
              <article key={t.id} className={styles.card}>
                <div className={styles.cardTop}>
                  <Badge>{cap(t.category)}</Badge>
                  <span className={styles.plats}>
                    {t.platforms.map((k) => (
                      <PlatformIcon key={k} platform={k} size={16} />
                    ))}
                  </span>
                </div>
                <div className={styles.name}>{t.name}</div>
                <div className={styles.body}>{t.content}</div>
                {t.tags.length > 0 && (
                  <div className={styles.tags}>
                    {t.tags.map((g) => (
                      <span key={g} className={styles.tag}>
                        #{g}
                      </span>
                    ))}
                  </div>
                )}
                <div className={styles.foot}>
                  {canPost && (
                    <Button size="sm" onClick={() => use(t)}>
                      Use template
                    </Button>
                  )}
                  {canDelete && (
                    <Button size="sm" variant="danger" onClick={() => setDel(t)}>
                      Delete
                    </Button>
                  )}
                  {mine && canPost && (
                    <Menu
                      items={[
                        {
                          label: 'Edit template',
                          onSelect: () =>
                            setDraft({ id: t.id, name: t.name, content: t.content, category: t.category, platforms: t.platforms, tags: t.tags }),
                        },
                      ]}
                      trigger={
                        <button type="button" className={styles.iconBtn} aria-label={`More actions for ${t.name}`}>
                          <svg width="14" height="14" viewBox="0 0 16 16" fill="currentColor" aria-hidden="true">
                            <circle cx="3" cy="8" r="1.4" />
                            <circle cx="8" cy="8" r="1.4" />
                            <circle cx="13" cy="8" r="1.4" />
                          </svg>
                        </button>
                      }
                    />
                  )}
                </div>
              </article>
            );
          })}
        </div>
      )}

      <Modal
        open={!!draft}
        onClose={() => !saving && setDraft(null)}
        title={draft?.id ? 'Edit template' : 'New template'}
        description="Templates prefill the composer. Use [brackets] for blanks to fill in later."
        footer={
          <>
            <Button variant="secondary" onClick={() => setDraft(null)} disabled={saving}>
              Cancel
            </Button>
            <Button loading={saving} disabled={!canSave} onClick={save}>
              {draft?.id ? 'Save changes' : 'Create template'}
            </Button>
          </>
        }
      >
        {draft && (
          <div className={styles.form}>
            <Input label="Name" value={draft.name} placeholder="Weekly tip" onChange={(e) => setDraft({ ...draft, name: e.target.value })} />
            <Textarea
              label="Body"
              value={draft.content}
              rows={5}
              placeholder="This week's tip: [tip]. Try it and tell us how it went."
              helper="Use [brackets] for blanks"
              onChange={(e) => setDraft({ ...draft, content: e.target.value })}
            />
            <Dropdown
              label="Category"
              items={CATEGORIES.map((c) => ({ value: c, label: cap(c) }))}
              value={draft.category}
              onChange={(v) => setDraft({ ...draft, category: v as TemplateCategory })}
            />
            <Dropdown
              multi
              label="Networks"
              placeholder="Any network"
              items={PLATFORM_KEYS.map((k) => ({ value: k, label: PLATFORM_NAMES[k], icon: platformLogo(k, undefined, 12) }))}
              renderIcon={(o) => <PlatformIcon platform={o.value as PlatformKey} size={20} />}
              values={draft.platforms}
              onChange={(v) => setDraft({ ...draft, platforms: v as PlatformKey[] })}
            />
            <TagInput label="Tags" values={draft.tags} onChange={(tags) => setDraft({ ...draft, tags })} placeholder="launch, tips…" />
          </div>
        )}
      </Modal>

      <Modal
        open={!!del}
        onClose={() => !deleting && setDel(null)}
        title={`Delete “${del?.name ?? ''}”?`}
        description="Posts already made from it are not affected."
        footer={
          <>
            <Button variant="secondary" onClick={() => setDel(null)} disabled={deleting}>
              Cancel
            </Button>
            <Button variant="danger" loading={deleting} onClick={confirmDelete}>
              Delete
            </Button>
          </>
        }
      />
    </>
  );
}
