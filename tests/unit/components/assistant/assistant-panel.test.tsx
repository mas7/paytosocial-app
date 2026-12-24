import { useRouter } from 'next/navigation';

import { render, screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';

import AssistantPanel from '@/components/assistant/AssistantPanel';
import { ToastProvider } from '@/components/ds';
import { apiBrowser } from '@/lib/api/browser';
import { ApiError } from '@/lib/api/errors';

let isViewer = false;
jest.mock('@/app/dashboard/DashboardContext', () => ({
  useDashboard: () => ({
    user: { name: 'Tom Merritt' },
    workspace: { id: 'ws-1', name: 'Acme' },
    isOwner: true,
    isViewer,
    trial: { active: true, daysLeft: 20 },
  }),
}));
jest.mock('@/lib/api/browser', () => ({
  apiBrowser: { get: jest.fn(), post: jest.fn(), delete: jest.fn() },
}));
const api = apiBrowser as jest.Mocked<typeof apiBrowser>;
const base = '/api/v1/workspaces/ws-1/assistant';

const proposal = {
  id: 'prop-1',
  content: 'Three lessons from Q3.',
  targets: [{ channel_id: 'a-li', platform: 'linkedin', name: 'Acme', handle: 'acme' }],
  scheduled_for: '2099-10-17T07:00:00+00:00',
  status: 'pending',
  post_id: null,
  expires_at: '2099-10-17T08:00:00+00:00',
};

const reply = (overrides: Record<string, unknown> = {}) => ({
  success: true,
  data: {
    conversation_id: 'conv-1',
    message: { id: 'm-2', role: 'assistant', content: 'Here is a **draft**. Confirm below.', created_at: '2026-10-13T10:00:00Z' },
    proposals: [proposal],
    ...overrides,
  },
});

const refresh = jest.fn();

function renderPanel() {
  return render(
    <ToastProvider>
      <AssistantPanel open onClose={jest.fn()} prompt={null} />
    </ToastProvider>
  );
}

async function ask(text: string) {
  await userEvent.type(screen.getByRole('textbox'), `${text}{enter}`);
}

beforeAll(() => {
  HTMLDialogElement.prototype.showModal = function showModal() {
    this.setAttribute('open', '');
  };
  HTMLDialogElement.prototype.close = function close() {
    this.removeAttribute('open');
  };
  Element.prototype.scrollIntoView = jest.fn();
});

beforeEach(() => {
  jest.clearAllMocks();
  isViewer = false;
  (useRouter as jest.Mock).mockReturnValue({ refresh });
});

it('sends the message to the workspace assistant and continues the same conversation', async () => {
  api.post.mockResolvedValueOnce(reply({ proposals: [] })).mockResolvedValueOnce(reply({ proposals: [] }));
  renderPanel();

  await ask('What is scheduled?');
  expect(api.post).toHaveBeenCalledWith(`${base}/messages`, { message: 'What is scheduled?' });
  expect(await screen.findByText('draft')).toBeVisible();

  await ask('And next week?');
  await waitFor(() => expect(api.post).toHaveBeenLastCalledWith(`${base}/messages`, { message: 'And next week?', conversation_id: 'conv-1' }));
});

it('shows a drafted post and creates it only when confirmed', async () => {
  api.post.mockResolvedValueOnce(reply()).mockResolvedValueOnce({ success: true, data: { id: 'post-9' } });
  renderPanel();

  await ask('Schedule a LinkedIn post Friday');
  const card = await screen.findByRole('group', { name: 'Drafted post' });
  expect(card).toHaveTextContent('Three lessons from Q3.');
  expect(card).toHaveTextContent('@acme · LinkedIn');

  await userEvent.click(within(card).getByRole('button', { name: 'Schedule post' }));
  expect(api.post).toHaveBeenLastCalledWith(`${base}/proposals/prop-1/confirm`);
  expect(await within(card).findByRole('link', { name: 'Open post' })).toHaveAttribute('href', '/dashboard/posts/post-9');
  expect(refresh).toHaveBeenCalled();
});

it('discards a draft and explains a refused confirmation', async () => {
  api.post
    .mockResolvedValueOnce(reply())
    .mockRejectedValueOnce(new ApiError(422, 'Posts must be scheduled at least five minutes in the future.', 'SCHEDULE_TOO_SOON', 'validation_error', null, {}))
    .mockResolvedValueOnce({ success: true, data: { ...proposal, status: 'discarded' } });
  renderPanel();

  await ask('Schedule it');
  const card = await screen.findByRole('group', { name: 'Drafted post' });
  await userEvent.click(within(card).getByRole('button', { name: 'Schedule post' }));
  expect(await within(card).findByText('Posts must be scheduled at least five minutes in the future.')).toBeVisible();

  await userEvent.click(within(card).getByRole('button', { name: 'Discard' }));
  expect(api.post).toHaveBeenLastCalledWith(`${base}/proposals/prop-1/discard`);
  expect(await within(card).findByText('Discarded')).toBeVisible();
});

it('lets viewers read drafts but not create them', async () => {
  isViewer = true;
  api.post.mockResolvedValueOnce(reply());
  renderPanel();

  await ask('Draft something');
  const card = await screen.findByRole('group', { name: 'Drafted post' });
  expect(within(card).queryByRole('button', { name: /Schedule post|Create post/ })).not.toBeInTheDocument();
});

it('explains the daily limit instead of failing silently', async () => {
  api.post.mockRejectedValueOnce(
    new ApiError(429, 'The assistant daily message limit has been reached. It resets at midnight UTC.', 'ASSISTANT_DAILY_LIMIT', 'rate_limit_error', null, {})
  );
  renderPanel();

  await ask('Hello');
  expect(await screen.findByText(/daily message limit has been reached/)).toBeVisible();
});

it('opens a past conversation with its drafts and clears it for good', async () => {
  api.get
    .mockResolvedValueOnce({ success: true, data: { conversations: [{ id: 'conv-7', title: 'Q3 post', message_count: 2, last_message_at: '2026-10-12T09:00:00Z' }] } })
    .mockResolvedValueOnce({
      success: true,
      data: {
        id: 'conv-7',
        title: 'Q3 post',
        messages: [
          { id: 'm-1', role: 'user', content: 'Draft the Q3 post', created_at: '2026-10-12T09:00:00Z' },
          { id: 'm-2', role: 'assistant', content: 'Done, confirm below.', created_at: '2026-10-12T09:00:01Z' },
        ],
        proposals: [{ ...proposal, status: 'confirmed', post_id: 'post-3' }],
      },
    });
  api.delete.mockResolvedValue({ success: true });
  renderPanel();

  await userEvent.click(screen.getByRole('button', { name: 'Conversations' }));
  await userEvent.click(await screen.findByRole('button', { name: /Q3 post/ }));

  expect(api.get).toHaveBeenLastCalledWith(`${base}/conversations/conv-7`);
  expect(await screen.findByText('Done, confirm below.')).toBeVisible();
  expect(screen.getByRole('link', { name: 'Open post' })).toHaveAttribute('href', '/dashboard/posts/post-3');

  await userEvent.click(screen.getByRole('button', { name: 'Clear' }));
  expect(api.delete).toHaveBeenCalledWith(`${base}/conversations/conv-7`);
  await waitFor(() => expect(screen.queryByText('Done, confirm below.')).not.toBeInTheDocument());
});
