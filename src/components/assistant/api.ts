import { apiBrowser } from '@/lib/api/browser';
import { ApiError } from '@/lib/api/errors';

/** A post the assistant drafted. Nothing is created until someone confirms it. */
export interface Proposal {
  id: string;
  content: string;
  targets: { channel_id: string; platform: string; name: string; handle: string | null }[];
  scheduled_for: string | null;
  status: 'pending' | 'confirmed' | 'discarded' | 'expired';
  post_id: string | null;
  expires_at: string;
}

export interface StoredMessage {
  id: string;
  role: 'user' | 'assistant';
  content: string;
  created_at: string;
}

export interface ConversationSummary {
  id: string;
  title: string | null;
  message_count: number;
  last_message_at: string | null;
}

/** The workspace assistant's endpoints (Laravel stores conversations until they are cleared). */
export function assistantApi(workspaceId: string) {
  const base = `/api/v1/workspaces/${workspaceId}/assistant`;
  return {
    send: async (message: string, conversationId: string | null) =>
      (
        await apiBrowser.post<{ data: { conversation_id: string; message: StoredMessage; proposals: Proposal[] } }>(
          `${base}/messages`,
          conversationId ? { message, conversation_id: conversationId } : { message }
        )
      ).data,
    conversations: async () =>
      (await apiBrowser.get<{ data: { conversations: ConversationSummary[] } }>(`${base}/conversations`)).data.conversations,
    conversation: async (id: string) =>
      (await apiBrowser.get<{ data: { id: string; messages: StoredMessage[]; proposals: Proposal[] } }>(`${base}/conversations/${id}`)).data,
    clear: (id: string) => apiBrowser.delete(`${base}/conversations/${id}`),
    confirm: async (id: string) => (await apiBrowser.post<{ data: { id: string } }>(`${base}/proposals/${id}/confirm`)).data,
    discard: async (id: string) => (await apiBrowser.post<{ data: Proposal }>(`${base}/proposals/${id}/discard`)).data,
  };
}

/** The API's own message when it refused; a plain fallback when it never answered. */
export function assistantError(error: unknown, fallback: string): string {
  return error instanceof ApiError && error.status !== 0 ? (error.firstFieldError() ?? error.message) : fallback;
}
