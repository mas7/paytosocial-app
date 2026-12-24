import type { ReactNode } from 'react';

import { useRouter } from 'next/navigation';

import { render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';

import AnalyticsClient, { type AnalyticsData } from './AnalyticsClient';

const push = jest.fn();

jest.mock('../PageHeader', () => ({
  __esModule: true,
  default: ({ title, actions }: { title: string; actions: React.ReactNode }) => (
    <header>
      <h1>{title}</h1>
      {actions}
    </header>
  ),
}));
jest.mock('@/components/ds', () => ({
  BarChart: () => <div>Daily bars</div>,
  Button: ({ children, onClick }: { children: ReactNode; onClick?: () => void }) => (
    <button onClick={onClick}>{children}</button>
  ),
  Donut: () => <div>Network distribution</div>,
  HealthStrip: ({ items }: { items: { label: string; note?: string }[] }) => (
    <div>
      {items.map((item) => (
        <span key={item.label}>
          {item.label} {item.note}
        </span>
      ))}
    </div>
  ),
  Heatmap: () => <div>Publishing heatmap</div>,
  LineChart: () => <div>Cumulative published</div>,
  PlatformMark: () => <span aria-hidden="true" />,
  Segmented: ({
    items,
    onChange,
  }: {
    items: { value: string; label: string }[];
    onChange: (value: string) => void;
  }) => (
    <div>
      {items.map((item) => (
        <button key={item.value} onClick={() => onChange(item.value)}>
          {item.label}
        </button>
      ))}
    </div>
  ),
  Tooltip: ({ children }: { children: ReactNode }) => children,
  ease: (value: number) => value,
  useChartClock: () => ({ progress: 1, replay: jest.fn() }),
}));

const zero: AnalyticsData = {
  range: '30d',
  days: 30,
  start: '2026-08-18T10:42:00.000Z',
  end: '2026-09-16T10:42:00.000Z',
  events: [],
  tz: 'UTC',
  system: null,
};

beforeEach(() => {
  (useRouter as jest.Mock).mockReturnValue({ push });
});

it('renders a stable zero-data state and all four summary tiles', () => {
  render(<AnalyticsClient data={zero} />);

  expect(screen.getByText('No published posts in this period')).toBeVisible();
  expect(screen.getAllByText('Published')[0].parentElement).toHaveTextContent('0');
  expect(screen.getByText('Networks').parentElement).toHaveTextContent('0');
  expect(screen.getByText('Success rate').parentElement).toHaveTextContent('—');
  expect(screen.getByText('Most active').parentElement).toHaveTextContent('No posts yet');
});

it('calculates seeded charts, network ranking, and owner health without spend', () => {
  render(
    <AnalyticsClient
      data={{
        ...zero,
        days: 7,
        range: '7d',
        start: '2026-09-10T00:00:00.000Z',
        events: [
          { t: '2026-09-15T09:00:00.000Z', kind: 'published', platform: 'x' },
          { t: '2026-09-16T12:00:00.000Z', kind: 'published', platform: 'x' },
          { t: '2026-09-16T13:00:00.000Z', kind: 'failed', platform: 'tt' },
        ],
        system: { down: 1, warn: 0 },
      }}
    />
  );

  expect(screen.getAllByText('Published')[0].parentElement).toHaveTextContent('2');
  expect(screen.getByText('Networks').parentElement).toHaveTextContent('1');
  expect(screen.queryByText(/Spend|\$0\.75|not charged/)).not.toBeInTheDocument();
  expect(screen.getByText('Success rate').parentElement).toHaveTextContent('67%');
  expect(screen.getByText('Most active').parentElement).toHaveTextContent('X');
  expect(screen.getByText(/Platforms/)).toHaveTextContent('1 disconnected');
  expect(screen.queryByText(/Payments|Stripe|Database/)).not.toBeInTheDocument();
});

it('navigates between supported ranges', async () => {
  render(<AnalyticsClient data={zero} />);

  await userEvent.click(screen.getByRole('button', { name: '7D' }));
  expect(push).toHaveBeenCalledWith('/dashboard/analytics?range=7d');
});
