import { useRouter } from 'next/navigation';

import { render, screen, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';

import OperationsClient, { type FailedJob, type SystemHealth } from '@/app/dashboard/admin/operations/OperationsClient';
import { ToastProvider } from '@/components/ds';
import { apiBrowser } from '@/lib/api/browser';
import { ApiError } from '@/lib/api/errors';

jest.mock('@/lib/api/browser', () => ({ apiBrowser: { post: jest.fn() } }));
const post = apiBrowser.post as jest.Mock;
const refresh = jest.fn();

const healthy: SystemHealth = {
  status: 'ok',
  checks: {
    database: { ok: true },
    cache: { ok: true },
    horizon: { status: 'running' },
    scheduler: { ok: true, last_run_at: '2026-10-13T10:00:00+00:00' },
    queues: { publishing: { size: 3 }, webhooks: { size: 0 }, default: { size: null } },
    failed_jobs: { count: 1 },
  },
};

const failed: FailedJob[] = [
  {
    uuid: '9b2f4c1e-1111-4222-8333-444455556666',
    job: 'App\\Modules\\Publishing\\Jobs\\PublishTargetJob',
    connection: 'redis',
    queue: 'publishing',
    error: 'RuntimeException: provider timed out',
    failed_at: '2026-10-13 09:00:00',
  },
];

function view(canRun = true, health = healthy) {
  return render(
    <ToastProvider>
      <OperationsClient health={health} failedJobs={failed} canRun={canRun} />
    </ToastProvider>
  );
}

beforeEach(() => {
  jest.clearAllMocks();
  (useRouter as jest.Mock).mockReturnValue({ refresh });
});

it('shows each check, the queue backlog and the failed jobs', () => {
  view();

  const strip = screen.getByRole('status');
  expect(strip).toHaveTextContent('Database');
  expect(strip).toHaveTextContent('Horizon');
  expect(strip).toHaveTextContent('running');
  expect(screen.getByText('publishing')).toBeVisible();
  expect(screen.getByText('unknown')).toBeVisible();
  expect(screen.getByText('PublishTargetJob')).toBeVisible();
  expect(screen.getByText('RuntimeException: provider timed out')).toBeVisible();
});

it('flags a degraded system', () => {
  view(true, { ...healthy, status: 'degraded', checks: { ...healthy.checks, horizon: { status: 'inactive' }, scheduler: { ok: false, last_run_at: null } } });

  expect(screen.getByText(/System degraded/)).toBeVisible();
  expect(screen.getByRole('status')).toHaveTextContent('inactive');
  expect(screen.getByRole('status')).toHaveTextContent('no heartbeat');
});

it('retries a failed job', async () => {
  post.mockResolvedValue({ success: true, data: { status: 'queued' } });
  view();

  await userEvent.click(screen.getByRole('button', { name: 'Retry PublishTargetJob' }));

  expect(post).toHaveBeenCalledWith('/api/v1/admin/operations/failed-jobs/9b2f4c1e-1111-4222-8333-444455556666/retry');
  expect(await screen.findByText('Job queued again')).toBeVisible();
  expect(refresh).toHaveBeenCalled();
});

it('runs a scheduled task and shows its output', async () => {
  post.mockResolvedValue({ success: true, data: { task: 'dispatch-due-posts', exit_code: 0, output: 'Queued 2 due posts.' } });
  view();

  await userEvent.click(screen.getByRole('button', { name: 'Run Publish due posts' }));

  expect(post).toHaveBeenCalledWith('/api/v1/admin/operations/tasks/dispatch-due-posts/run');
  const result = await screen.findByRole('region', { name: 'Last run' });
  expect(result).toHaveTextContent('dispatch-due-posts · exit 0');
  expect(within(result).getByText('Queued 2 due posts.')).toBeVisible();
});

it('reports a refused run', async () => {
  post.mockRejectedValue(new ApiError(403, 'This action is unauthorized.', 'FORBIDDEN', 'authorization_error', null, {}));
  view();

  await userEvent.click(screen.getByRole('button', { name: 'Run Send trial reminders' }));

  expect(await screen.findByText('This action is unauthorized.')).toBeVisible();
});

it('keeps the tools read-only without the run permission', () => {
  view(false);

  expect(screen.queryByRole('button', { name: /^Retry|^Run/ })).not.toBeInTheDocument();
  expect(screen.getByText(/You can view operations but not run them/)).toBeVisible();
});
