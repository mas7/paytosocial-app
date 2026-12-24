import { useRouter } from 'next/navigation';

import { render, screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';

import { ToastProvider } from '@/components/ds';
import { apiBrowser } from '@/lib/api/browser';
import { ApiError } from '@/lib/api/errors';

import IntegrationsClient, { type ApiKeyDto, type WebhookDto } from './IntegrationsClient';

jest.mock('@/lib/api/browser', () => ({
  apiBrowser: { get: jest.fn(), post: jest.fn(), patch: jest.fn(), delete: jest.fn() },
}));
const api = apiBrowser as jest.Mocked<typeof apiBrowser>;
const base = '/api/v1/workspaces/workspace-1';

const refresh = jest.fn();
const keys: ApiKeyDto[] = [
  {
    id: 'key-1',
    name: 'Production',
    prefix: 'ptsl_liv',
    status: 'active',
    lastUsedAt: null,
    createdAt: '2026-09-01T08:00:00.000Z',
  },
];
const hooks: WebhookDto[] = [
  {
    id: 'hook-1',
    url: 'https://example.com/hooks/paytosocial',
    events: 2,
    status: 'active',
    lastSuccessAt: '2026-09-16T08:00:00.000Z',
    lastFailureAt: null,
  },
];

function view() {
  return render(
    <ToastProvider>
      <IntegrationsClient keys={keys} webhooks={hooks} workspaceId="workspace-1" />
    </ToastProvider>
  );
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
  (useRouter as jest.Mock).mockReturnValue({ refresh });
  Object.defineProperty(navigator, 'clipboard', {
    configurable: true,
    value: { writeText: jest.fn().mockResolvedValue(undefined) },
  });
  api.post.mockResolvedValue({ success: true });
  api.patch.mockResolvedValue({ success: true });
  api.delete.mockResolvedValue({ success: true });
});

it('creates a scoped API key and shows it once', async () => {
  api.post.mockResolvedValueOnce({ data: { id: 'key-2' }, raw_key: 'ptsl_live_secret' });
  view();

  await userEvent.click(screen.getByRole('button', { name: 'Create API key' }));
  const create = screen.getByRole('dialog', { name: 'Create API key' });
  // One kind of key: there is no live/test choice.
  expect(within(create).queryByRole('radiogroup', { name: 'Environment' })).not.toBeInTheDocument();
  expect(within(create).queryByText('Environment')).not.toBeInTheDocument();
  await userEvent.type(within(create).getByLabelText('Name'), 'Zapier');
  await userEvent.click(within(create).getByRole('checkbox', { name: /Read posts/ }));
  await userEvent.click(within(create).getByRole('checkbox', { name: /Read analytics/ }));
  await userEvent.click(within(create).getByRole('button', { name: 'Create key' }));

  await waitFor(() =>
    expect(api.post).toHaveBeenCalledWith(`${base}/api-keys`, { name: 'Zapier', scopes: ['posts:read', 'analytics:read'] })
  );
  const reveal = screen.getByRole('dialog', { name: 'Your new API key' });
  expect(reveal).toHaveTextContent('ptsl_live_secret');
  await userEvent.click(within(reveal).getByRole('button', { name: 'Copy' }));
  expect(await within(reveal).findByRole('button', { name: 'Copied' })).toBeVisible();
});

it('shows why a key could not be created', async () => {
  api.post.mockRejectedValueOnce(
    new ApiError(422, 'The given data was invalid.', null, 'validation_error', null, { name: ['The name has already been taken.'] })
  );
  view();

  await userEvent.click(screen.getByRole('button', { name: 'Create API key' }));
  const create = screen.getByRole('dialog', { name: 'Create API key' });
  await userEvent.type(within(create).getByLabelText('Name'), 'Production');
  await userEvent.click(within(create).getByRole('checkbox', { name: /Read posts/ }));
  await userEvent.click(within(create).getByRole('button', { name: 'Create key' }));

  expect(await within(create).findByText('The name has already been taken.')).toBeVisible();
});

it('revokes keys and shows code that matches the API', async () => {
  view();

  expect(screen.getByText(/Authorization: Bearer ptsl_live_…/)).toBeVisible();
  expect(screen.getByText(/"channel_id"/)).toBeVisible();
  await userEvent.click(screen.getByRole('tab', { name: 'JavaScript' }));
  expect(screen.getByText(/await fetch\(/)).toBeVisible();
  expect(screen.queryByText(/@paytosocial\/sdk|new PayToSocial/)).not.toBeInTheDocument();

  await userEvent.click(screen.getByRole('button', { name: 'Revoke' }));
  const dialog = screen.getByRole('dialog', { name: 'Revoke Production?' });
  await userEvent.click(within(dialog).getByRole('button', { name: 'Revoke' }));
  await waitFor(() => expect(api.post).toHaveBeenCalledWith(`${base}/api-keys/key-1/revoke`));
  expect(refresh).toHaveBeenCalled();
});

it('adds an endpoint for current events and links the signing spec', async () => {
  api.post.mockResolvedValueOnce({ success: true, data: { id: 'hook-2', secret: 'whsec_abc' } });
  view();

  await userEvent.click(screen.getByRole('tab', { name: /Webhooks 1/ }));
  expect(screen.getByRole('link', { name: /Standard Webhooks/ })).toHaveAttribute('href', 'https://www.standardwebhooks.com/');
  await userEvent.click(screen.getByRole('button', { name: 'Add endpoint' }));
  const add = screen.getByRole('dialog', { name: 'Add endpoint' });
  await userEvent.type(within(add).getByLabelText('Endpoint URL'), 'https://example.com/in');
  await userEvent.click(within(add).getByRole('combobox'));
  expect(screen.queryByRole('option', { name: 'account.token_expiring' })).not.toBeInTheDocument();
  await userEvent.click(screen.getByRole('option', { name: 'account.reconnect_required' }));
  await userEvent.click(within(add).getByRole('button', { name: 'Add endpoint' }));

  await waitFor(() =>
    expect(api.post).toHaveBeenCalledWith(`${base}/webhooks`, { url: 'https://example.com/in', events: ['account.reconnect_required'] })
  );
  expect(screen.getByRole('dialog', { name: 'Endpoint added' })).toHaveTextContent('whsec_abc');
});

it('disables and removes endpoints', async () => {
  view();

  await userEvent.click(screen.getByRole('tab', { name: /Webhooks 1/ }));
  await userEvent.click(screen.getByRole('button', { name: 'Disable' }));
  expect(api.patch).toHaveBeenCalledWith(`${base}/webhooks/hook-1`, { status: 'disabled' });

  await userEvent.click(screen.getByRole('button', { name: 'Remove https://example.com/hooks/paytosocial' }));
  const dialog = screen.getByRole('dialog', { name: 'Remove endpoint?' });
  await userEvent.click(within(dialog).getByRole('button', { name: 'Remove' }));
  await waitFor(() => expect(api.delete).toHaveBeenCalledWith(`${base}/webhooks/hook-1`));
});

it('lists recent deliveries and redelivers one', async () => {
  api.get.mockResolvedValue({
    success: true,
    data: {
      deliveries: [
        { id: 'd-1', event_id: 'evt_1', event_type: 'post.published', status: 'failed', attempts: 12, last_response_status: 500, last_error: 'Server error', next_attempt_at: null, delivered_at: null, created_at: '2026-09-16T08:00:00.000Z' },
        { id: 'd-2', event_id: 'evt_2', event_type: 'post.created', status: 'succeeded', attempts: 1, last_response_status: 200, last_error: null, next_attempt_at: null, delivered_at: '2026-09-16T07:00:00.000Z', created_at: '2026-09-16T07:00:00.000Z' },
      ],
      pagination: { total: 2 },
    },
  });
  view();

  await userEvent.click(screen.getByRole('tab', { name: /Webhooks 1/ }));
  await userEvent.click(screen.getByRole('button', { name: 'Deliveries for https://example.com/hooks/paytosocial' }));

  const log = await screen.findByRole('dialog', { name: 'Recent deliveries' });
  expect(api.get).toHaveBeenCalledWith(`${base}/webhooks/hook-1/deliveries?limit=20`);
  const rows = await within(log).findAllByRole('listitem');
  expect(rows[0]).toHaveTextContent('post.published');
  expect(rows[0]).toHaveTextContent('Failed · HTTP 500 · 12 attempts');
  expect(rows[0]).toHaveTextContent('Server error');
  expect(rows[1]).toHaveTextContent('Delivered · HTTP 200');

  await userEvent.click(within(rows[0]).getByRole('button', { name: 'Redeliver' }));
  expect(api.post).toHaveBeenCalledWith(`${base}/webhooks/hook-1/deliveries/d-1/redeliver`);
  expect(await screen.findByText('Redelivery queued')).toBeVisible();
});
