import { useRouter } from 'next/navigation';

import { render, screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';

import { ToastProvider } from '@/components/ds';
import { apiBrowser } from '@/lib/api/browser';
import { ApiError } from '@/lib/api/errors';

import NewWorkspaceClient from './NewWorkspaceClient';

jest.mock('@/lib/api/browser', () => ({ apiBrowser: { post: jest.fn(), delete: jest.fn() } }));
const post = apiBrowser.post as jest.Mock;
const del = apiBrowser.delete as jest.Mock;

const push = jest.fn();
const back = jest.fn();
const refresh = jest.fn();
const setActiveWorkspace = jest.fn();
const setUserWorkspaces = jest.fn();

jest.mock('@/contexts/WorkspaceContext', () => ({
  useWorkspace: () => ({
    userWorkspaces: [],
    setUserWorkspaces,
    setActiveWorkspace,
  }),
}));

function view(noWorkspace = false) {
  return render(
    <ToastProvider>
      <NewWorkspaceClient noWorkspace={noWorkspace} />
    </ToastProvider>
  );
}

beforeEach(() => {
  post.mockReset();
  (useRouter as jest.Mock).mockReturnValue({ push, back, refresh });
});

it('validates the name and creates exactly once through the workspace API', async () => {
  let release: (value: unknown) => void = () => undefined;
  post.mockReturnValue(
    new Promise((resolve) => {
      release = resolve;
    })
  );
  view();
  const submit = screen.getByRole('button', { name: 'Create workspace' });
  expect(submit).toBeDisabled();

  await userEvent.type(screen.getByLabelText(/^Workspace name/), 'Northbank Coffee');
  await userEvent.dblClick(submit);
  expect(post).toHaveBeenCalledTimes(1);
  expect(post).toHaveBeenCalledWith('/api/v1/workspaces', { name: 'Northbank Coffee' });

  release({
    data: {
      id: 'workspace-1',
      name: 'Northbank Coffee',
      slug: 'northbank-coffee',
      settings: {},
      created_at: '2026-09-04T08:00:00.000Z',
      updated_at: '2026-09-04T08:00:00.000Z',
    },
  });
  await waitFor(() => expect(push).toHaveBeenCalledWith('/dashboard'));
  expect(setActiveWorkspace).toHaveBeenCalledWith(expect.objectContaining({ id: 'workspace-1', role: 'owner' }));
});

it('shows server errors, re-enables submission, and explains the no-workspace state', async () => {
  post.mockRejectedValue(new ApiError(422, 'The given data was invalid.', null, 'validation_error', null, { name: ['The name field must not be greater than 255 characters.'] }));
  view(true);

  expect(screen.getByText('You need a workspace to continue.')).toBeVisible();
  expect(screen.queryByRole('button', { name: 'Cancel' })).not.toBeInTheDocument();
  await userEvent.type(screen.getByLabelText(/^Workspace name/), 'Acme');
  await userEvent.click(screen.getByRole('button', { name: 'Create workspace' }));
  expect(await screen.findByText('The name field must not be greater than 255 characters.')).toBeVisible();
  expect(screen.getByRole('button', { name: 'Create workspace' })).toBeEnabled();
});

it('still offers export and account deletion to a user without any workspace', async () => {
  HTMLDialogElement.prototype.showModal = function showModal() {
    this.setAttribute('open', '');
  };
  del.mockResolvedValue(undefined);
  view(true);

  expect(screen.getByRole('button', { name: 'Export my data' })).toBeVisible();
  await userEvent.click(screen.getByRole('button', { name: 'Delete account' }));
  const dialog = screen.getByRole('dialog', { name: 'Delete your account?' });
  await userEvent.type(within(dialog).getByLabelText('Password'), 'secret-password');
  await userEvent.click(within(dialog).getByRole('button', { name: 'Delete account' }));

  expect(del).toHaveBeenCalledWith('/api/v1/me', { password: 'secret-password' });
  await waitFor(() => expect(push).toHaveBeenCalledWith('/'));
});

it('keeps account controls off the page when the user is only adding another workspace', () => {
  view(false);

  expect(screen.queryByRole('button', { name: 'Delete account' })).not.toBeInTheDocument();
});
