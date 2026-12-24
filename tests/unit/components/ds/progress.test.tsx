import { render, screen } from '@testing-library/react';

import { InlineAlert, ProgressRing, PublishProgress, SetupChecklist } from '@/components/ds';

describe('design-system progress components', () => {
  it('clamps progress to its maximum', () => {
    render(<ProgressRing value={45} max={30} label="Trial days left" />);

    expect(screen.getByRole('progressbar', { name: 'Trial days left' })).toHaveAttribute(
      'aria-valuenow',
      '30'
    );
  });

  it('counts only actionable setup steps', () => {
    render(
      <SetupChecklist
        title="Get set up"
        description="Three steps and you're publishing."
        steps={[
          { key: 'account', title: 'Connect an account', description: 'Nine networks', done: true },
          { key: 'post', title: 'Create a post', description: 'First post', done: false },
          {
            key: 'card',
            title: 'Add a card',
            description: 'Owner only',
            done: false,
            counts: false,
          },
        ]}
      />
    );

    expect(screen.getByText('1 of 2')).toBeVisible();
  });

  it('shows that a failed publish was not posted', () => {
    render(<PublishProgress stage="failed" network="TikTok" />);

    expect(screen.getByText('Failed on TikTok')).toBeVisible();
    expect(screen.getByText('Not posted')).toBeVisible();
    expect(screen.queryByText(/charged|authoris/i)).not.toBeInTheDocument();
  });

  it('names the active network while publishing, without payment steps', () => {
    render(<PublishProgress stage="publishing" network="X" />);

    expect(screen.getByText('Prepared')).toBeVisible();
    expect(screen.getByText('Publishing to X')).toBeVisible();
    expect(screen.getByText('Live')).toBeVisible();
    expect(screen.queryByText(/\$/)).not.toBeInTheDocument();
  });

  it('announces a blocking alert', () => {
    render(<InlineAlert tone="blocking">Your free trial has ended.</InlineAlert>);

    expect(screen.getByRole('alert')).toHaveTextContent('Your free trial has ended.');
  });
});
