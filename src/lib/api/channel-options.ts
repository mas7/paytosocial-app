import { apiBrowser } from './browser';
import type { ApiChannelOptions, ChannelOptionName, Resource } from './contracts';

/**
 * A channel's choices for one per-post option, for the composer's pickers. Pinterest boards and sections are
 * cached by Laravel for ten minutes; TikTok creator info is read fresh on every call, as TikTok requires.
 */
export async function fetchChannelOptions(
  workspaceId: string,
  channelId: string,
  name: ChannelOptionName,
  params: { board_id?: string } = {}
): Promise<ApiChannelOptions> {
  const path = `/api/v1/workspaces/${encodeURIComponent(workspaceId)}/channels/${encodeURIComponent(channelId)}/options/${name}`;
  const query = params.board_id ? new URLSearchParams({ board_id: params.board_id }).toString() : '';

  return (await apiBrowser.get<Resource<ApiChannelOptions>>(query ? `${path}?${query}` : path)).data;
}
