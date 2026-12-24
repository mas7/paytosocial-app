import { useRouter } from 'next/navigation';

import { render, screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';

import { ToastProvider } from '@/components/ds';
import { apiBrowser } from '@/lib/api/browser';
import { ApiError } from '@/lib/api/errors';

import TemplatesClient, { type TemplateDto } from './TemplatesClient';

let canPost = true;
const push = jest.fn();
const refresh = jest.fn();

jest.mock('../DashboardContext', () => ({
  useDashboard: () => ({
    canPost,
    isOwner: true,
    isAdmin: false,
    user: { id: 'user-1' },
    workspace: { id: 'ws-1' },
  }),
}));
jest.mock('@/lib/api/browser', () => ({ apiBrowser: { post: jest.fn(), patch: jest.fn(), delete: jest.fn() } }));
const api = apiBrowser as jest.Mocked<typeof apiBrowser>;
const base = '/api/v1/workspaces/ws-1';

const templates: TemplateDto[] = [
  {
    id: 'template-1',
    name: 'Launch day',
    description: null,
    content: 'We just launched [product].',
    category: 'announcement',
    platforms: ['x', 'li'],
    tags: ['launch'],
    createdBy: 'user-1',
    createdAt: '2026-09-01T08:00:00.000Z',
  },
  {
    id: 'template-2',
    name: 'Weekly tip',
    description: null,
    content: 'This week: [tip].',
    category: 'educational',
    platforms: ['x'],
    tags: [],
    createdBy: 'other-user',
    createdAt: '2026-09-02T08:00:00.000Z',
  },
];

function view(rows = templates) {
  return render(
    <ToastProvider>
      <TemplatesClient templates={rows} />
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
});

beforeEach(() => {
  jest.clearAllMocks();
  api.post.mockResolvedValue({ success: true });
  api.patch.mockResolvedValue({ success: true });
  api.delete.mockResolvedValue({ success: true });
  canPost = true;
  (useRouter as jest.Mock).mockReturnValue({ push, refresh });
});

it('filters categories and opens the composer with the selected template', async () => {
  view();

  await userEvent.click(screen.getByRole('button', { name: 'Announcement' }));
  expect(screen.getByText('Launch day')).toBeVisible();
  expect(screen.queryByText('Weekly tip')).not.toBeInTheDocument();

  await userEvent.click(screen.getByRole('button', { name: 'Use template' }));
  expect(api.post).toHaveBeenCalledWith(`${base}/templates/template-1/use`);
  expect(push).toHaveBeenCalledWith('/dashboard/posts/new?template=template-1');
});

it('creates a template through the workspace API', async () => {
  view([]);

  await userEvent.click(screen.getAllByRole('button', { name: 'New template' })[0]);
  const dialog = screen.getByRole('dialog', { name: 'New template' });
  await userEvent.type(within(dialog).getByLabelText('Name'), 'Campaign recap');
  await userEvent.type(within(dialog).getByLabelText(/^Body/), 'Highlights from campaign.');
  await userEvent.click(within(dialog).getByRole('button', { name: 'Create template' }));

  await waitFor(() =>
    expect(api.post).toHaveBeenCalledWith(`${base}/templates`, expect.objectContaining({ name: 'Campaign recap', content: 'Highlights from campaign.' }))
  );
  expect(refresh).toHaveBeenCalled();
});

it('edits a template in place and shows why a save was refused', async () => {
  api.patch.mockRejectedValueOnce(
    new ApiError(422, 'The given data was invalid.', null, 'validation_error', null, { name: ['The name field must not be greater than 255 characters.'] })
  );
  view();

  await userEvent.click(screen.getByRole('button', { name: 'More actions for Launch day' }));
  await userEvent.click(screen.getByRole('menuitem', { name: 'Edit template' }));
  const dialog = screen.getByRole('dialog', { name: 'Edit template' });
  await userEvent.click(within(dialog).getByRole('button', { name: 'Save changes' }));

  expect(api.patch).toHaveBeenCalledWith(`${base}/templates/template-1`, expect.objectContaining({ name: 'Launch day', platforms: ['twitter', 'linkedin'] }));
  expect(await screen.findByText('The name field must not be greater than 255 characters.')).toBeVisible();
});

it('keeps a failed delete recoverable and hides all mutations from viewers', async () => {
  api.delete.mockRejectedValue(ApiError.network());
  const first = view();

  await userEvent.click(screen.getAllByRole('button', { name: 'Delete' })[0]);
  const dialog = screen.getByRole('dialog', { name: 'Delete “Launch day”?' });
  await userEvent.click(within(dialog).getByRole('button', { name: 'Delete' }));
  expect(await screen.findByText("Couldn't delete the template")).toBeVisible();
  expect(api.delete).toHaveBeenCalledWith(`${base}/templates/template-1`);
  expect(dialog).toHaveAttribute('open');

  first.unmount();
  canPost = false;
  view();
  expect(screen.queryByRole('button', { name: 'New template' })).not.toBeInTheDocument();
  expect(screen.queryByRole('button', { name: 'Use template' })).not.toBeInTheDocument();
  expect(screen.queryByRole('button', { name: 'Delete' })).not.toBeInTheDocument();
});
