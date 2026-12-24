/** Shapes of the Laravel API resources the frontend reads. Grown page by page during the cutover. */

import type { WorkspaceRole } from '@/lib/permissions';

export interface CurrentUser {
  id: string;
  email: string;
  name: string;
  image: string | null;
  emailVerified: boolean;
  /** Internal staff permissions such as platform.operations.view; empty for customers. */
  platform_permissions: string[];
  /** The platform admin signed in as this user; null outside impersonation. */
  impersonator: Impersonator | null;
}

/** The platform admin behind an impersonated session. */
export interface Impersonator {
  id: string;
  name: string | null;
  email: string;
}

export interface Resource<T> {
  data: T;
}

export interface Preferences {
  timezone: string;
  date_format: string;
  email_notifications: boolean;
  post_reminders: boolean;
  weekly_reports: boolean;
}

export interface Pagination {
  total: number;
  page: number;
  limit: number;
  total_pages: number;
  has_next_page: boolean;
  has_previous_page: boolean;
}

/** A workspace as the signed-in member sees it, including their role. */
export interface Workspace {
  id: string;
  name: string;
  slug: string;
  settings: Record<string, unknown>;
  role?: WorkspaceRole;
  created_at: string;
  updated_at: string;
}

export interface Subscription {
  status: string;
  trial_ends_at: string | null;
  on_trial: boolean;
  price_cents: number;
  currency: string;
  interval: string;
  ends_at: string | null;
  on_grace_period: boolean;
  can_manage: boolean;
}

/** The owner's plan that covers a workspace (`/workspaces/{w}/plan`). */
export interface ApiWorkspacePlan {
  owner: { name: string | null; email: string } | null;
  plan: Omit<Subscription, 'can_manage'> | null;
  can_publish: boolean;
  blocked_reason: 'subscription_required' | 'email_verification_required' | null;
}

/** One account outcome for the analytics charts. */
export interface ApiPublishOutcome {
  t: string;
  kind: 'published' | 'failed';
  platform: string;
}

export type AccountHealthStatus = 'healthy' | 'needs_attention' | 'disconnected';

/** What a channel is on its platform: a Facebook Page, a LinkedIn Organization ("Company page"), a profile… */
export type ChannelKind = 'page' | 'organization' | 'profile' | 'business_account' | 'channel' | 'group';

/** One destination posts are published to (`GET …/channels`). Never carries tokens. */
export interface ApiChannel {
  id: string;
  platform: string;
  kind: ChannelKind;
  name: string;
  handle: string | null;
  avatar_url: string | null;
  status: 'active' | 'needs_reconnect' | 'lost_access';
  /** Derived from the channel, its login and its token expiry (same rule as the shell's nav dot). */
  health_status: AccountHealthStatus;
  token_expires_at: string | null;
  last_post_at: string | null;
  /** Scheduled posts still to go to this channel (pending targets). */
  scheduled_posts: number;
  /** The login the channel is reached through ("connected via …"). */
  connection: { id: string; provider: string; name: string; status: 'active' | 'needs_reconnect' } | null;
  created_at?: string;
}

/** One OAuth login in the workspace (`GET …/connections`). */
export interface ApiConnection {
  id: string;
  provider: string;
  /** The platforms this login can add channels on, e.g. facebook and instagram for a Facebook login. */
  platforms: string[];
  name: string;
  avatar_url: string | null;
  status: 'active' | 'needs_reconnect';
  token_expires_at: string | null;
  created_at: string | null;
  /** The channels this login reaches (not removed); listed by `GET …/connections` only. */
  channels?: ApiConnectionChannel[];
}

/** A channel as the login removal confirmation lists it. */
export interface ApiConnectionChannel {
  id: string;
  platform: string;
  kind: ChannelKind;
  name: string;
  handle: string | null;
  scheduled_posts: number;
}

/** Scheduled posts with a pending target on a channel that needs reconnecting, or that PayToSocial lost access to. */
export interface ApiUnhealthyScheduledPosts {
  needs_reconnect: number;
  lost_access: number;
}

/** `GET …/channels` (and `GET /api/v1/channels` for API keys). */
export interface ApiChannelList {
  channels: ApiChannel[];
  total: number;
  unhealthy_scheduled_posts: ApiUnhealthyScheduledPosts;
}

/** A per-post option a channel lists choices for: Pinterest boards and sections, YouTube privacy, TikTok creator info, Instagram post types. */
export type ChannelOptionName = 'boards' | 'sections' | 'privacy' | 'creator_info' | 'post_types';

/** A channel's choices for one per-post option (`GET …/channels/{id}/options/{name}`, dashboard only). Never carries tokens. */
export interface ApiChannelOptions {
  name: ChannelOptionName;
  available: boolean;
  /** Why there is nothing to choose, when `available` is false. */
  reason: string | null;
  options: { value: string; label: string }[];
  /** TikTok creator info only. */
  creator?: { nickname: string | null; username: string | null; avatar_url: string | null; max_video_post_duration_sec: number | null };
  /** TikTok creator info only: interactions the creator has turned off, which must stay off. */
  interactions?: { comment_disabled: boolean; duet_disabled: boolean; stitch_disabled: boolean };
}

/** One place a login can publish to, listed live for the pick screen (`GET …/connections/{id}/destinations`). */
export interface ApiDestination {
  external_id: string;
  platform: string;
  kind: ChannelKind;
  name: string;
  handle: string | null;
  avatar_url: string | null;
  can_publish: boolean;
  /** Why it cannot be published to, when `can_publish` is false. */
  reason: string | null;
  /** The channel it was already added as, or null. */
  channel_id: string | null;
}

export interface ApiTarget {
  id: string;
  channel_id: string;
  platform: string;
  status: string;
  platform_settings: Record<string, unknown>;
  external_post_id: string | null;
  external_url: string | null;
  error_code: string | null;
  error_message: string | null;
  attempts: number;
  published_at: string | null;
}

export interface ApiPost {
  id: string;
  user_id: string;
  workspace_id: string;
  content: string;
  media_urls: string[];
  status: string;
  scheduled_for: string | null;
  published_at: string | null;
  targets: ApiTarget[];
  created_at: string;
  updated_at: string;
}

export interface ApiTemplateSummary {
  id: string;
  name: string;
  category: string | null;
}

export interface ApiTemplate extends ApiTemplateSummary {
  workspace_id: string;
  created_by: string | null;
  description: string | null;
  content: string;
  media_placeholders: unknown[] | null;
  platforms: string[] | null;
  tags: string[] | null;
  created_at: string;
  updated_at: string;
}

export interface ApiNotification {
  id: string;
  type: string;
  data: Record<string, unknown>;
  read_at: string | null;
  created_at: string;
}

export interface ApiMember {
  id: string;
  user_id: string;
  role: WorkspaceRole;
  name: string | null;
  email: string;
  image: string | null;
  joined_at: string;
  invited_by: string | null;
}

export interface ApiInvitation {
  id: string;
  email: string;
  role: WorkspaceRole;
  status: string;
  invited_by: string | null;
  accepted_at: string | null;
  created_at: string;
  expires_at: string;
}

export interface ApiTeam {
  members: ApiMember[];
  invitations: ApiInvitation[];
}

export interface ApiInvitationPreview {
  email: string;
  role: WorkspaceRole;
  status: string;
  expires_at: string;
  workspace_name: string;
  inviter_name: string;
  member_count: number;
  connected_platforms: string[];
}
