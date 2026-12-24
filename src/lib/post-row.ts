import type { ChipStatus } from '@/components/ds/StatusChip';
import { PLATFORM_NAMES, type PlatformKey } from '@/components/sections/hero-plan/platforms';
import type { ApiChannel, ApiMember, ApiPost } from '@/lib/api/contracts';
import { accountHandle, platformKey } from '@/lib/platform-key';

export type TargetStatus = 'pending' | 'publishing' | 'processing' | 'published' | 'failed' | 'reconciliation_required';

/** One channel a post goes to, with its own outcome. */
export interface PostTargetDto {
  id: string;
  accountId: string;
  platform: PlatformKey;
  accountHandle: string;
  /** The channel's own name (a Page or company name, or the profile's display name). */
  accountName: string;
  /** The raw username, without "@"; null for Pages and companies. */
  username: string | null;
  avatarUrl: string | null;
  /** A company or organisation page rather than a person. */
  organization: boolean;
  status: TargetStatus;
  errorMessage: string | null;
  url: string | null;
  publishedAt: string | null;
  /** Stored platform settings (TikTok privacy, YouTube privacy…), kept for duplicating. */
  settings: Record<string, unknown>;
}

/**
 * Post row as the dashboard list, drawer and detail page render it (no tokens, no raw API shape).
 * `platform`, `accountId` and `accountHandle` describe the first target; `targets` has them all.
 */
export interface PostRowDto {
  id: string;
  platform: PlatformKey;
  accountId: string;
  accountHandle: string;
  /** First line of the body, ≤ 60 chars. */
  title: string;
  body: string;
  status: ChipStatus;
  scheduledFor: string | null;
  publishedAt: string | null;
  createdAt: string;
  updatedAt: string;
  /** The first failed (or unconfirmed) account's reason. */
  errorMessage: string | null;
  mediaUrls: string[];
  /** The first live link. */
  platformPostUrl: string | null;
  targets: PostTargetDto[];
  /** Who wrote the post; null when they are no longer in the workspace. */
  createdBy: { id: string; name: string; image: string | null } | null;
}

const ROW_STATUS: Record<string, ChipStatus> = {
  draft: 'draft',
  scheduled: 'scheduled',
  publishing: 'publishing',
  published: 'published',
  failed: 'failed',
  partially_published: 'partial',
};

const VIDEO = /\.(mp4|webm|mov|m4v)(\?|$)/i;

/** True for a video file (by extension), which networks show with a play button. */
export const isVideoUrl = (url: string) => VIDEO.test(url);

/** "1 of 2 failed" for a partly published post, else the status in words. */
export function statusLabel(p: PostRowDto): string {
  if (p.status === 'partial') return `${p.targets.filter((t) => t.status === 'failed').length} of ${p.targets.length} failed`;
  return STATUS_WORD[p.status];
}

const STATUS_WORD: Record<ChipStatus, string> = {
  draft: 'Draft',
  scheduled: 'Scheduled',
  publishing: 'Publishing',
  published: 'Published',
  failed: 'Failed',
  partial: 'Partly published',
  review: 'Needs review',
};

export function postTitle(content: string): string {
  const line = content.split('\n').find((l) => l.trim()) ?? '';
  return line.length > 60 ? `${line.slice(0, 59).trimEnd()}…` : line || 'Untitled post';
}

export function toPostRow(p: ApiPost, channels: ApiChannel[], members: ApiMember[] = []): PostRowDto {
  const byId = new Map(channels.map((c) => [c.id, c]));
  const author = members.find((m) => m.user_id === p.user_id);
  const targets = p.targets.map<PostTargetDto>((t) => {
    const key = platformKey(t.platform);
    const c = byId.get(t.channel_id);
    return {
      id: t.id,
      accountId: t.channel_id,
      platform: key,
      accountHandle: c ? accountHandle(key, c.handle, c.name) : 'Removed account',
      accountName: c ? c.name || c.handle || 'Account' : 'Removed account',
      username: c?.handle ? c.handle.replace(/^@/, '') : null,
      avatarUrl: c?.avatar_url ?? null,
      organization: c?.kind === 'organization' || c?.kind === 'page',
      status: t.status as TargetStatus,
      errorMessage: t.error_message,
      url: t.external_url,
      publishedAt: t.published_at,
      settings: t.platform_settings,
    };
  });
  const lead = targets[0];
  const problem = targets.find((t) => t.status === 'failed' || t.status === 'reconciliation_required');

  return {
    id: p.id,
    platform: lead?.platform ?? 'x',
    accountId: lead?.accountId ?? '',
    accountHandle: lead?.accountHandle ?? 'Removed account',
    title: postTitle(p.content),
    body: p.content,
    status: ROW_STATUS[p.status] ?? 'draft',
    scheduledFor: p.scheduled_for,
    publishedAt: p.published_at,
    createdAt: p.created_at,
    updatedAt: p.updated_at,
    errorMessage: problem?.errorMessage ?? null,
    mediaUrls: p.media_urls,
    platformPostUrl: targets.find((t) => t.url)?.url ?? null,
    targets,
    createdBy: author ? { id: author.user_id, name: author.name || author.email, image: author.image } : null,
  };
}

/** "@acme" or "@acme +2 more". */
export function accountsLabel(p: PostRowDto): string {
  const more = p.targets.length - 1;
  return more > 0 ? `${p.accountHandle} +${more} more` : p.accountHandle;
}

/** "X", "X and LinkedIn", "X, LinkedIn and TikTok". */
export function networksLabel(p: PostRowDto): string {
  const names = [...new Set(p.targets.map((t) => t.platform))].map((k) => PLATFORM_NAMES[k]);
  if (!names.length) return PLATFORM_NAMES[p.platform];
  return names.length <= 2 ? names.join(' and ') : `${names.slice(0, -1).join(', ')} and ${names.at(-1)}`;
}

/** Targets a retry sends again: failed ones. Unconfirmed ones need a person to resolve them first. */
export function retryableTargets(p: PostRowDto): PostTargetDto[] {
  return p.targets.filter((t) => t.status === 'failed');
}

/** Posts in these states can no longer be edited or deleted. */
export function isLocked(p: PostRowDto): boolean {
  return p.status === 'publishing' || p.status === 'published' || p.status === 'partial';
}

/** The lead account's network name. */
export function networkName(p: PostRowDto) {
  return PLATFORM_NAMES[p.platform];
}

/** The instant a row sorts by: when it (will) publish, else when it was created. */
export function postWhen(p: PostRowDto): string {
  return p.publishedAt ?? p.scheduledFor ?? p.createdAt;
}

/** "Sep 16, 09:00" */
export function fmtDateTime(iso: string | null): string {
  if (!iso) return '—';
  const d = new Date(iso);
  const day = d.toLocaleDateString('en-US', { month: 'short', day: 'numeric' });
  const time = d.toLocaleTimeString('en-US', { hour: '2-digit', minute: '2-digit', hour12: false });
  return `${day}, ${time}`;
}

const DAY_MS = 864e5;
const startOfDay = (t: number) => new Date(new Date(t).toDateString()).getTime();

/** "Today", "Tomorrow", "Yesterday", else "Mon 19 Oct". Call after mount: it depends on the browser's clock and time zone. */
export function fmtDay(iso: string, now = Date.now()): string {
  const diff = Math.round((startOfDay(Date.parse(iso)) - startOfDay(now)) / DAY_MS);
  if (diff === 0) return 'Today';
  if (diff === 1) return 'Tomorrow';
  if (diff === -1) return 'Yesterday';
  const d = new Date(iso);
  return `${d.toLocaleDateString('en-GB', { weekday: 'short' })} ${d.getDate()} ${d.toLocaleDateString('en-GB', { month: 'short' })}`;
}

/** "2:05 PM" */
export function fmtTime(iso: string): string {
  return new Date(iso).toLocaleTimeString('en-US', { hour: 'numeric', minute: '2-digit', hour12: true });
}

/** List order: newest first, by when the post was created. */
export function postOrder(a: PostRowDto, b: PostRowDto): number {
  return Date.parse(b.createdAt) - Date.parse(a.createdAt);
}

/** "just now" · "2h ago" · "1d ago" · "Sep 9" */
export function fmtRelative(iso: string, now = Date.now()): string {
  const diff = now - Date.parse(iso);
  if (diff < 60e3) return 'just now';
  if (diff < 36e5) return `${Math.floor(diff / 6e4)}m ago`;
  if (diff < 864e5) return `${Math.floor(diff / 36e5)}h ago`;
  if (diff < 7 * 864e5) return `${Math.floor(diff / 864e5)}d ago`;
  return new Date(iso).toLocaleDateString('en-US', { month: 'short', day: 'numeric' });
}
