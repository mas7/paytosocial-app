import { render, screen } from '@testing-library/react';

import AuthShell from '@/app/auth/AuthShell';

it.each(['sign-in', 'sign-up', 'invite', 'not-found'] as const)(
  'renders the %s product stage as decoration',
  (variant) => {
    render(
      <AuthShell variant={variant}>
        <p>Form content</p>
      </AuthShell>
    );

    expect(screen.getByText('Form content')).toBeVisible();
    expect(screen.getByTestId('auth-stage')).toHaveAttribute('aria-hidden', 'true');
  }
);
