import { PLATFORM_NAMES, type PlatformKey } from '@/components/sections/hero-plan/platforms';
import type { ChannelKind } from '@/lib/api/contracts';
import type { SocialPlatform } from '@/types/social';

/** DB platform id → design-system key (icons, colours, names live in hero-plan/platforms.ts). */
export const PLATFORM_KEY: Record<SocialPlatform, PlatformKey> = {
  twitter: 'x',
  linkedin: 'li',
  facebook: 'fb',
  instagram: 'ig',
  tiktok: 'tt',
  youtube: 'yt',
  pinterest: 'pi',
  snapchat: 'sc',
  threads: 'th',
};

export const SOCIAL_PLATFORM = Object.fromEntries(
  Object.entries(PLATFORM_KEY).map(([social, key]) => [key, social])
) as Record<PlatformKey, SocialPlatform>;

export const PLATFORM_KEYS = Object.keys(SOCIAL_PLATFORM) as PlatformKey[];

export function platformKey(platform: string): PlatformKey {
  return PLATFORM_KEY[platform as SocialPlatform] ?? 'x';
}

export function platformName(platform: string): string {
  return PLATFORM_NAMES[platformKey(platform)];
}

/** "@handle" on handle-first networks, the page / channel name elsewhere. */
export function accountHandle(key: PlatformKey, username: string | null, name: string | null): string {
  const handleFirst = key === 'x' || key === 'ig' || key === 'tt' || key === 'th' || key === 'sc';
  if (handleFirst && username) return username.startsWith('@') ? username : `@${username}`;
  return name || username || 'Account';
}

const CHANNEL_KIND_LABEL: Record<ChannelKind, string> = {
  page: 'Page',
  organization: 'Company page',
  profile: 'Profile',
  business_account: 'Business account',
  channel: 'Channel',
  group: 'Group',
};

/** What a channel is called on its card and in "Post to": "Page", "Company page", "Profile"… */
export function channelKindLabel(kind: ChannelKind): string {
  return CHANNEL_KIND_LABEL[kind] ?? 'Profile';
}
