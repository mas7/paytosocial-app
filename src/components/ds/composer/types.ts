import type { PlatformKey } from '@/components/sections/hero-plan/platforms';

export type AccountHealth = 'ok' | 'warn' | 'down';

export interface ComposerAccount {
  id: string;
  platform: PlatformKey;
  /** "@alexm" — shown on the pill and in previews. */
  handle: string;
  /** Second line on the pill: the channel kind ("Page", "Company page", "Profile"…) or a token warning. */
  sub: string;
  health: AccountHealth;
  initials: string;
  /** Avatar image; the initials show when there is none. */
  avatarUrl?: string;
  /** Display name for LinkedIn/Facebook/X previews; defaults to the bare handle. */
  displayName?: string;
  /** An organisation's page (a LinkedIn Company page): previews show a square avatar. */
  organization?: boolean;
}

export interface ComposerMedia {
  id: string;
  url: string;
  video?: boolean;
  /** "0:42" — video only. */
  duration?: string;
  /** 0–99 while uploading; omit (or 100) when done. */
  progress?: number;
}

export interface ComposerTemplate {
  id: string;
  name: string;
  text: string;
  sub?: string;
}

export interface ComposerSettings {
  /** Who can view the TikTok video: one of the creator's own levels, null until chosen (TikTok allows no default). */
  ttPrivacy: TikTokPrivacyLevel;
  ttComments: boolean;
  ttDuet: boolean;
  ttStitch: boolean;
  ttBranded: boolean;
  igType: 'post' | 'reel' | 'story';
  /** Pinterest board id, required before publishing. */
  piBoard: string | null;
  /** Section of that board, optional; cleared when the board changes. */
  piSection: string | null;
  ytPrivacy: 'public' | 'unlisted' | 'private';
}

/** One choice in a channel's option list. */
export interface ComposerOption {
  value: string;
  label: string;
}

/** A channel's choices for one per-post option, as the channel options endpoint lists them. */
export interface ComposerChannelOptions {
  available: boolean;
  /** Why there is nothing to choose, when `available` is false. */
  reason: string | null;
  options: ComposerOption[];
  /** TikTok creator info only. */
  creator?: {
    nickname: string | null;
    username: string | null;
    avatar_url: string | null;
    max_video_post_duration_sec: number | null;
  };
  /** TikTok creator info only: interactions the creator has turned off. */
  interactions?: { comment_disabled: boolean; duet_disabled: boolean; stitch_disabled: boolean };
}

/** The option lists the composer loads from the provider (YouTube privacy and Instagram post types are fixed). */
export type ComposerOptionName = 'boards' | 'sections' | 'creator_info';

/** Loads one option list for a channel. Reject with an Error: its message is shown in that channel's settings. */
export type ComposerOptionsLoader = (
  accountId: string,
  name: ComposerOptionName,
  params?: { board_id: string }
) => Promise<ComposerChannelOptions>;

/** Where one option list of one channel stands. */
export type ComposerOptionState =
  | { status: 'loading' }
  | { status: 'ready'; data: ComposerChannelOptions }
  | { status: 'error'; message: string };

/** One selected account and its own platform settings. */
export interface ComposerTarget {
  accountId: string;
  platform: PlatformKey;
  settings: ComposerSettings;
}

export interface ComposerPayload {
  /** Selected accounts, in the order they are listed. */
  targets: ComposerTarget[];
  text: string;
  media: ComposerMedia[];
  when: 'now' | 'schedule';
  /** Local date + `HH:MM` + IANA zone, schedule only. */
  date?: Date;
  time?: string;
  timezone?: string;
}

export type PublishStage = 'prepare' | 'publish' | 'live';

/** What the AI should write for: the selected networks and the strictest character limit. */
export interface ComposerAiContext {
  platforms: PlatformKey[];
  limit: number;
}

export interface ComposerAi {
  /** Pill labels, e.g. ["Rewrite", "Shorten", "Hashtags"]. */
  actions: string[];
  /** Runs an action pill or a free-form prompt against the current text. */
  run: (
    actionOrPrompt: string,
    text: string,
    context: ComposerAiContext
  ) => Promise<{ title: string; text: string }[]>;
}

/** Character limits per platform (the counter and over-limit error follow the selected account). */
export const PLATFORM_LIMITS: Record<PlatformKey, number> = {
  x: 280,
  th: 500,
  li: 3000,
  ig: 2200,
  fb: 63206,
  tt: 2200,
  yt: 5000,
  pi: 500,
  sc: 250,
};

export const DEFAULT_SETTINGS: ComposerSettings = {
  ttPrivacy: null,
  ttComments: true,
  ttDuet: true,
  ttStitch: true,
  ttBranded: false,
  igType: 'post',
  piBoard: null,
  piSection: null,
  ytPrivacy: 'public',
};

/** TikTok Direct Post privacy level (must be user-selected; no default). */
export type TikTokPrivacyLevel =
  | 'PUBLIC_TO_EVERYONE'
  | 'MUTUAL_FOLLOW_FRIENDS'
  | 'FOLLOWER_OF_CREATOR'
  | 'SELF_ONLY'
  | null;

/** Shape stored in `posts.platform_settings` and read by the TikTok adapter. */
export interface TikTokPostSettingsData {
  privacy_level: TikTokPrivacyLevel;
  disable_comment: boolean;
  disable_duet: boolean;
  disable_stitch: boolean;
  brand_content_toggle: boolean;
  brand_organic_toggle: boolean;
}

/** TikTok's privacy levels in the words the composer shows. */
export const TIKTOK_PRIVACY_LABELS: Record<NonNullable<TikTokPrivacyLevel>, string> = {
  PUBLIC_TO_EVERYONE: 'Everyone',
  MUTUAL_FOLLOW_FRIENDS: 'Friends',
  FOLLOWER_OF_CREATOR: 'Followers',
  SELF_ONLY: 'Only me',
};

const isTikTokPrivacy = (v: unknown): v is NonNullable<TikTokPrivacyLevel> =>
  typeof v === 'string' && v in TIKTOK_PRIVACY_LABELS;

export function toTikTokSettings(s: ComposerSettings): TikTokPostSettingsData {
  return {
    privacy_level: s.ttPrivacy,
    disable_comment: !s.ttComments,
    disable_duet: !s.ttDuet,
    disable_stitch: !s.ttStitch,
    brand_content_toggle: s.ttBranded,
    brand_organic_toggle: false,
  };
}

export function fromTikTokSettings(p: Partial<TikTokPostSettingsData>): Partial<ComposerSettings> {
  return {
    ttPrivacy: isTikTokPrivacy(p.privacy_level) ? p.privacy_level : null,
    ttComments: !p.disable_comment,
    ttDuet: !p.disable_duet,
    ttStitch: !p.disable_stitch,
    ttBranded: !!p.brand_content_toggle,
  };
}
