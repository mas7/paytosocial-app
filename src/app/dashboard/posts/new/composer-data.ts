import type { ComposerAccount, ComposerSettings, ComposerTemplate } from '@/components/ds';
import { fromTikTokSettings } from '@/components/ds/composer/types';
import type { ApiChannel, ApiPost, ApiTemplate } from '@/lib/api/contracts';
import { accountHandle, channelKindLabel, platformKey } from '@/lib/platform-key';
import { isVideoUrl } from '@/lib/post-row';

import type { ComposerInitial } from './ComposerClient';

const DAY = 864e5;
const pad = (n: number) => String(n).padStart(2, '0');
/** Same key the DS DatePicker uses for its dots (`dateKey` there is client-only). */
const dayKey = (d: Date) => `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}`;

const HEALTH = { healthy: 'ok', needs_attention: 'warn', disconnected: 'down' } as const;

function initials(s: string): string {
  return (
    s
      .replace(/^@/, '')
      .split(/[\s._-]+/)
      .filter(Boolean)
      .slice(0, 2)
      .map((w) => w[0]!.toUpperCase())
      .join('') || '?'
  );
}

/** "Post to": one pill per channel, with its avatar, name and kind ("Page", "Company page"…). */
export function toComposerAccounts(channels: ApiChannel[]): ComposerAccount[] {
  return channels.map((c) => {
    const key = platformKey(c.platform);
    const handle = accountHandle(key, c.handle, c.name);
    const health = HEALTH[c.health_status];
    const expires = c.token_expires_at ? Date.parse(c.token_expires_at) : null;
    const sub =
      health === 'warn' && expires
        ? `Token expires in ${Math.max(1, Math.ceil((expires - Date.now()) / DAY))}d`
        : channelKindLabel(c.kind);
    return {
      id: c.id,
      platform: key,
      handle,
      sub,
      health,
      initials: initials(c.name || c.handle || handle),
      avatarUrl: c.avatar_url ?? undefined,
      displayName: c.name,
      organization: c.kind === 'organization',
    };
  });
}

export function toComposerTemplates(templates: ApiTemplate[]): ComposerTemplate[] {
  return templates.map((t) => ({ id: t.id, name: t.name, text: t.content, sub: t.category ?? undefined }));
}

/** Scheduled posts per local day, for the dots in the date picker. */
export function scheduledDays(posts: ApiPost[]): Record<string, number> {
  const days: Record<string, number> = {};
  for (const p of posts) {
    if (p.status !== 'scheduled' || !p.scheduled_for) continue;
    const k = dayKey(new Date(p.scheduled_for));
    days[k] = (days[k] ?? 0) + 1;
  }
  return days;
}

const text = (v: unknown) => (typeof v === 'string' && v !== '' ? v : null);
const YOUTUBE_PRIVACY: ComposerSettings['ytPrivacy'][] = ['public', 'unlisted', 'private'];
const INSTAGRAM_TYPES: ComposerSettings['igType'][] = ['post', 'reel', 'story'];

/** The composer settings a target's stored platform settings stand for, or null for networks without any. */
export function settingsFromTarget(platform: string, stored: Record<string, unknown>): Partial<ComposerSettings> | null {
  switch (platformKey(platform)) {
    case 'tt':
      return fromTikTokSettings(stored);
    case 'pi':
      return { piBoard: text(stored.board_id), piSection: text(stored.board_section_id) };
    case 'yt': {
      const privacy = YOUTUBE_PRIVACY.find((p) => p === stored.privacy);
      return privacy ? { ytPrivacy: privacy } : null;
    }
    case 'ig': {
      const type = INSTAGRAM_TYPES.find((t) => t === stored.post_type);
      return type ? { igType: type } : null;
    }
    default:
      return null;
  }
}

/** The composer state for editing a post: every target with its own settings. */
export function composerInitialFromPost(post: ApiPost): ComposerInitial {
  const settings: Record<string, Partial<ComposerSettings>> = {};
  for (const t of post.targets) {
    const restored = settingsFromTarget(t.platform, t.platform_settings ?? {});
    if (restored) settings[t.channel_id] = restored;
  }

  return {
    accountIds: post.targets.map((t) => t.channel_id),
    text: post.content,
    scheduledFor: post.scheduled_for ?? undefined,
    media: post.media_urls.map((url, i) => ({ id: `m${i}`, url, video: isVideoUrl(url) })),
    settings,
  };
}
