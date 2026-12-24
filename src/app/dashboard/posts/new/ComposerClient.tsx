'use client';

import { useCallback, useMemo, useRef } from 'react';

import { useRouter } from 'next/navigation';

import {
  Composer,
  type ComposerAccount,
  type ComposerAi,
  type ComposerMedia,
  type ComposerOptionsLoader,
  type ComposerPayload,
  type ComposerSettings,
  type ComposerTarget,
  type ComposerTemplate,
  type PublishStage,
  useToast,
} from '@/components/ds';
import { toTikTokSettings } from '@/components/ds/composer/types';
import { apiBrowser } from '@/lib/api/browser';
import { fetchChannelOptions } from '@/lib/api/channel-options';
import type { ApiPost } from '@/lib/api/contracts';
import { ApiError } from '@/lib/api/errors';
import { SOCIAL_PLATFORM } from '@/lib/platform-key';

import PageHeader from '../../PageHeader';

export interface ComposerInitial {
  accountIds?: string[];
  text?: string;
  /** ISO instant; split into local date + time on the client. */
  scheduledFor?: string;
  media?: ComposerMedia[];
  /** Platform settings per channel id (edit). */
  settings?: Record<string, Partial<ComposerSettings>>;
}

interface Props {
  workspaceId: string;
  editId?: string;
  accounts: ComposerAccount[];
  templates: ComposerTemplate[];
  scheduled: Record<string, number>;
  initial: ComposerInitial;
}

const MIN_LEAD = 6 * 60 * 1000; // the API rejects anything under 5 min; 6 covers latency
const SHORT_DATE = new Intl.DateTimeFormat('en-US', { month: 'short', day: 'numeric' });
const pad = (n: number) => String(n).padStart(2, '0');

/** Wall-clock `date` + `HH:MM` in IANA zone `tz` → instant. Falls back to the browser zone. */
// ponytail: single Intl round-trip; off by an hour inside a DST switch-over — add a second pass if it matters.
function toInstant(date: Date, time: string, tz?: string): Date {
  const [h, m] = time.split(':').map(Number);
  const local = new Date(date.getFullYear(), date.getMonth(), date.getDate(), h, m);
  if (!tz) return local;
  try {
    const guess = Date.UTC(date.getFullYear(), date.getMonth(), date.getDate(), h, m);
    const parts = new Intl.DateTimeFormat('en-US', {
      timeZone: tz,
      hourCycle: 'h23',
      year: 'numeric',
      month: '2-digit',
      day: '2-digit',
      hour: '2-digit',
      minute: '2-digit',
    }).formatToParts(new Date(guess));
    const g = Object.fromEntries(parts.map((p) => [p.type, Number(p.value)]));
    const shown = Date.UTC(g.year, g.month - 1, g.day, g.hour, g.minute);
    return new Date(guess - (shown - guess));
  } catch {
    return local;
  }
}

/** The settings Laravel stores for a target, checked there against the channel's own options. */
function platformSettings({ platform, settings }: ComposerTarget): Record<string, unknown> | undefined {
  switch (platform) {
    case 'tt':
      return { ...toTikTokSettings(settings) };
    case 'pi':
      return settings.piBoard
        ? { board_id: settings.piBoard, ...(settings.piSection ? { board_section_id: settings.piSection } : {}) }
        : undefined;
    case 'yt':
      return { privacy: settings.ytPrivacy };
    case 'ig':
      return { post_type: settings.igType };
    default:
      return undefined;
  }
}

/** The API's own message for a refused request; a plain fallback when it never answered. */
function failure(error: unknown, fallback: string): Error {
  if (error instanceof ApiError && error.status !== 0) return new Error(error.firstFieldError() ?? error.message);
  return new Error(fallback);
}

const AI_ACTIONS = ['Rewrite', 'Shorten', 'Hashtags', 'Punchier', 'Add CTA'];

export default function ComposerClient({
  workspaceId,
  editId,
  accounts,
  templates,
  scheduled,
  initial,
}: Props) {
  const router = useRouter();
  const toast = useToast();
  // Once a new post is saved, later attempts (a retried publish) update it instead of creating another.
  const savedId = useRef<string | null>(editId ?? null);
  const base = `/api/v1/workspaces/${workspaceId}`;

  const start = useMemo(() => {
    const d = initial.scheduledFor ? new Date(initial.scheduledFor) : null;
    return d && !Number.isNaN(d.getTime())
      ? { date: d, time: `${pad(d.getHours())}:${pad(d.getMinutes())}`, when: 'schedule' as const }
      : {};
  }, [initial.scheduledFor]);

  const upload = useCallback(
    async (files: File[], progress: (pct: number) => void) => {
      const form = new FormData();
      files.forEach((f) => form.append('files[]', f));
      const { data } = await apiBrowser.upload<{ data: { files: { url: string }[] } }>(`${base}/media`, form, progress);
      return data.files.map((f) => f.url);
    },
    [base]
  );

  const loadOptions = useCallback<ComposerOptionsLoader>(
    async (channelId, name, params) => {
      try {
        return await fetchChannelOptions(workspaceId, channelId, name, params);
      } catch (e) {
        throw failure(e, 'Could not load the options. Try again.');
      }
    },
    [workspaceId]
  );

  const body = (p: ComposerPayload, scheduledFor: string | null) => ({
    content: p.text,
    targets: p.targets.map((t) => {
      const settings = platformSettings(t);
      return settings ? { channel_id: t.accountId, platform_settings: settings } : { channel_id: t.accountId };
    }),
    media_urls: p.media.map((m) => m.url),
    scheduled_for: scheduledFor,
  });

  /** Create or update; resolves with the post id. */
  const save = async (data: ReturnType<typeof body>, fail: string): Promise<string> => {
    try {
      const res = savedId.current
        ? await apiBrowser.patch<{ data: ApiPost }>(`${base}/posts/${savedId.current}`, data)
        : await apiBrowser.post<{ data: ApiPost }>(`${base}/posts`, data);
      savedId.current = res.data.id;
      return res.data.id;
    } catch (e) {
      throw failure(e, fail);
    }
  };

  const onPublish = async (p: ComposerPayload, progress: (s: PublishStage) => void) => {
    if (p.when === 'now') {
      const id = await save(body(p, null), 'Could not save the post.');
      progress('publish');
      try {
        await apiBrowser.post(`${base}/posts/${id}/publish`);
      } catch (e) {
        throw failure(e, 'The post was saved as a draft but could not be queued. Try publishing it again.');
      }
      // Delivery is queued; the post page shows each account's result as it lands.
      router.push(`/dashboard/posts/${id}`);
      return { queued: true };
    }

    let at = toInstant(p.date!, p.time!, p.timezone);
    if (at.getTime() < Date.now() + MIN_LEAD) at = new Date(Date.now() + MIN_LEAD);
    await save(body(p, at.toISOString()), editId ? 'Could not save your changes.' : 'Could not schedule the post.');
    toast({
      tone: 'success',
      title: editId
        ? 'Changes saved'
        : `Scheduled for ${SHORT_DATE.format(at)} · ${pad(at.getHours())}:${pad(at.getMinutes())}`,
      description: `Publishes to ${p.targets.length} channel${p.targets.length === 1 ? '' : 's'} automatically.`,
    });
    router.push('/dashboard/posts');
  };

  const onSaveDraft = async (p: ComposerPayload) => {
    await save(body(p, null), 'Could not save the draft.');
    toast({
      tone: 'success',
      title: 'Draft saved',
      description: 'Nothing is scheduled.',
    });
    router.push('/dashboard/posts');
  };

  const cancel = () => {
    if (window.history.length > 1) router.back();
    else router.push('/dashboard/posts');
  };

  const ai = useMemo<ComposerAi>(
    () => ({
      actions: AI_ACTIONS,
      run: async (action, text, { platforms, limit }) => {
        const { data } = await apiBrowser.post<{ data: { text: string } }>(`${base}/assistant/rewrite`, {
          instruction: action,
          text,
          platforms: platforms.map((k) => SOCIAL_PLATFORM[k]),
          max_length: limit,
        });
        return [{ title: action, text: data.text }];
      },
    }),
    [base]
  );

  return (
    <>
      <PageHeader
        title={editId ? 'Edit post' : 'New post'}
        subline="Write once for every channel you pick. The preview shows each network as it will appear."
      />
      <Composer
        mode={editId ? 'edit' : 'new'}
        accounts={accounts}
        templates={templates}
        scheduled={scheduled}
        initial={{
          accountIds: initial.accountIds,
          text: initial.text,
          media: initial.media,
          settings: initial.settings,
          ...start,
        }}
        ai={ai}
        loadOptions={loadOptions}
        onPublish={onPublish}
        onSaveDraft={editId ? undefined : onSaveDraft}
        onCancel={cancel}
        onUpload={upload}
        onReconnect={() => router.push('/dashboard/accounts')}
        onConnectAnother={() => router.push('/dashboard/accounts')}
      />
    </>
  );
}
