import { useRouter } from 'next/navigation';

import { render, screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';

import { ToastProvider } from '@/components/ds';
import { apiBrowser } from '@/lib/api/browser';
import { ApiError } from '@/lib/api/errors';

import PlatformsClient, { type PlatformSwitch } from './PlatformsClient';

jest.mock('@/lib/api/browser', () => ({ apiBrowser: { patch: jest.fn() } }));
const patch = apiBrowser.patch as jest.Mock;
const refresh = jest.fn();

const platforms: PlatformSwitch[] = [
  { platform: 'twitter', name: 'Twitter / X', enabled: true, available: true, updated_at: null },
  {
    platform: 'linkedin',
    name: 'LinkedIn',
    enabled: false,
    available: true,
    updated_at: '2026-10-13T08:00:00Z',
  },
  { platform: 'snapchat', name: 'Snapchat', enabled: true, available: false, updated_at: null },
];

function view() {
  return render(
    <ToastProvider>
      <PlatformsClient platforms={platforms} />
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
  patch
    .mockReset()
    .mockImplementation((_url: string, body: { enabled: boolean }) =>
      Promise.resolve({ data: { enabled: body.enabled } })
    );
  (useRouter as jest.Mock).mockReturnValue({ refresh });
});

it('asks before switching a network off, then switches it off for everyone', async () => {
  view();

  await userEvent.click(screen.getByRole('switch', { name: 'Twitter / X' }));
  const dialog = screen.getByRole('dialog', { name: 'Switch off Twitter / X?' });
  expect(dialog).toHaveTextContent('scheduled');
  expect(patch).not.toHaveBeenCalled();
  await userEvent.click(within(dialog).getByRole('button', { name: 'Switch off' }));

  expect(patch).toHaveBeenCalledWith('/api/v1/admin/platforms/twitter', { enabled: false });
  await waitFor(() =>
    expect(screen.getByRole('switch', { name: 'Twitter / X' })).toHaveAttribute(
      'aria-checked',
      'false'
    )
  );
  expect(refresh).toHaveBeenCalled();
});

it('switches a network back on straight away', async () => {
  view();

  await userEvent.click(screen.getByRole('switch', { name: 'LinkedIn' }));

  expect(patch).toHaveBeenCalledWith('/api/v1/admin/platforms/linkedin', { enabled: true });
  await waitFor(() =>
    expect(screen.getByRole('switch', { name: 'LinkedIn' })).toHaveAttribute('aria-checked', 'true')
  );
});

it('cannot switch on a network that is not built yet', () => {
  view();

  expect(screen.getByRole('switch', { name: 'Snapchat' })).toBeDisabled();
  expect(screen.getByText('Not built yet')).toBeVisible();
});

it('keeps the switch where it was when the API refuses', async () => {
  patch.mockRejectedValueOnce(
    new ApiError(403, 'This action is forbidden.', 'FORBIDDEN', 'authorization_error', null, {})
  );
  view();

  await userEvent.click(screen.getByRole('switch', { name: 'LinkedIn' }));

  expect(await screen.findByText('This action is forbidden.')).toBeVisible();
  expect(screen.getByRole('switch', { name: 'LinkedIn' })).toHaveAttribute('aria-checked', 'false');
});
