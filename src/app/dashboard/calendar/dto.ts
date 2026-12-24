import type { CalendarPost, PostStatus } from '@/components/ds';
import type { PlatformKey } from '@/components/sections/hero-plan/platforms';
import type { ApiChannel, ApiPost } from '@/lib/api/contracts';
import { accountHandle, platformKey } from '@/lib/platform-key';

const POST_STATUSES: readonly string[] = [
  'draft',
  'scheduled',
  'publishing',
  'published',
  'failed',
];

/** Serialisable post for the home + calendar clients (no tokens, no raw rows). */
export interface PostDto {
  id: string;
  content: string;
  channelId: string;
  platform: PlatformKey;
  status: PostStatus;
  /** ISO: scheduled_for, else published_at, else created_at. */
  when: string;
  title: string;
  account: string;
  error?: string;
  url?: string;
}

export const postTitle = (content: string) =>
  content.split('\n')[0].trim().slice(0, 80) || 'Untitled post';

/**
 * Laravel posts publish to several channels; the home and calendar views show
 * each post once, through its first target. A post that missed some channels
 * shows as failed with the first failure's reason.
 */
export function toPostDtosFromApi(posts: ApiPost[], channels: ApiChannel[]): PostDto[] {
  const byId = new Map(channels.map((c) => [c.id, c]));
  return posts.map<PostDto>((p) => {
    const target = p.targets[0];
    const a = target ? byId.get(target.channel_id) : undefined;
    const platform = target ? platformKey(target.platform) : 'x';
    const status = p.status === 'partially_published' ? 'failed' : p.status;
    return {
      id: p.id,
      content: p.content,
      channelId: target?.channel_id ?? '',
      platform,
      status: POST_STATUSES.includes(status) ? (status as PostStatus) : 'draft',
      when: p.scheduled_for ?? p.published_at ?? p.created_at,
      title: postTitle(p.content),
      account: a ? accountHandle(platform, a.handle, a.name) : 'Account',
      error: p.targets.find((t) => t.status === 'failed')?.error_message ?? undefined,
      url: p.targets.find((t) => t.status === 'published')?.external_url ?? undefined,
    };
  });
}

export const hhmm = (d: Date) =>
  `${String(d.getHours()).padStart(2, '0')}:${String(d.getMinutes()).padStart(2, '0')}`;

export function toCalendarPost(p: PostDto): CalendarPost {
  const d = new Date(p.when);
  return {
    id: p.id,
    date: new Date(d.getFullYear(), d.getMonth(), d.getDate()),
    time: hhmm(d),
    platform: p.platform,
    status: p.status,
    title: p.title,
    account: p.account,
    body: p.content,
    error: p.error,
    url: p.url,
  };
}
