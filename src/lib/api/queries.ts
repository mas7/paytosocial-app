import type {
  ApiChannel,
  ApiChannelList,
  ApiConnection,
  ApiNotification,
  ApiPost,
  ApiPublishOutcome,
  ApiTeam,
  ApiTemplate,
  ApiWorkspacePlan,
  Pagination,
  Preferences,
  Resource,
  Subscription,
  Workspace,
} from './contracts';
import { ApiError } from './errors';
import { apiServer } from './server';

/** Server-side reads the dashboard pages share. Each one is a single Laravel API call. */

const ws = (workspaceId: string) => `/api/v1/workspaces/${encodeURIComponent(workspaceId)}`;

export async function fetchWorkspaces(): Promise<Workspace[]> {
  return (await apiServer<Resource<Workspace[]>>('/api/v1/workspaces')).data;
}

/** Published and failed account outcomes between two instants. */
export async function fetchOutcomes(workspaceId: string, from: Date, to: Date): Promise<ApiPublishOutcome[]> {
  const query = new URLSearchParams({ from: from.toISOString(), to: to.toISOString() });
  return (await apiServer<Resource<{ events: ApiPublishOutcome[] }>>(`${ws(workspaceId)}/analytics/outcomes?${query}`)).data.events;
}

export async function fetchPreferences(): Promise<Preferences> {
  // Unwrapped: this endpoint returns the preference object itself.
  return apiServer<Preferences>('/api/v1/me/preferences');
}

export async function fetchPlan(workspaceId: string): Promise<ApiWorkspacePlan> {
  return (await apiServer<Resource<ApiWorkspacePlan>>(`${ws(workspaceId)}/plan`)).data;
}

export async function fetchSubscription(): Promise<Subscription> {
  return (await apiServer<Resource<Subscription>>('/api/v1/billing/subscription')).data;
}

export async function fetchPosts(workspaceId: string, query = 'limit=100&sort=-updated_at'): Promise<{ posts: ApiPost[]; pagination: Pagination }> {
  return (await apiServer<Resource<{ posts: ApiPost[]; pagination: Pagination }>>(`${ws(workspaceId)}/posts?${query}`)).data;
}

/** The workspace's channels (not removed, on switched-on networks), newest first, with the scheduled posts going to unhealthy ones. */
export async function fetchChannelList(workspaceId: string): Promise<ApiChannelList> {
  return (await apiServer<Resource<ApiChannelList>>(`${ws(workspaceId)}/channels`)).data;
}

/** The workspace's channels (not removed, on switched-on networks), newest first. */
export async function fetchChannels(workspaceId: string): Promise<ApiChannel[]> {
  return (await fetchChannelList(workspaceId)).channels;
}

/** The workspace's logins with their channels, for "Use <name>'s login" and removing a login. */
export async function fetchConnections(workspaceId: string): Promise<ApiConnection[]> {
  return (await apiServer<Resource<{ connections: ApiConnection[] }>>(`${ws(workspaceId)}/connections`)).data.connections;
}

export async function fetchTemplates(workspaceId: string): Promise<ApiTemplate[]> {
  return (await apiServer<{ templates: ApiTemplate[] }>(`${ws(workspaceId)}/templates`)).templates;
}

/** One post with its targets, or null when it is not in this workspace. */
export async function fetchPost(workspaceId: string, postId: string): Promise<ApiPost | null> {
  try {
    return (await apiServer<Resource<ApiPost>>(`${ws(workspaceId)}/posts/${encodeURIComponent(postId)}`)).data;
  } catch (error) {
    if (error instanceof ApiError && error.status === 404) return null;
    throw error;
  }
}

export async function fetchUnreadNotifications(limit = 10): Promise<ApiNotification[]> {
  return (await apiServer<Resource<{ notifications: ApiNotification[] }>>(`/api/v1/me/notifications?filter[unread]=1&limit=${limit}`)).data.notifications;
}

export async function fetchTeam(workspaceId: string): Promise<ApiTeam> {
  return (await apiServer<Resource<ApiTeam>>(`${ws(workspaceId)}/team`)).data;
}
