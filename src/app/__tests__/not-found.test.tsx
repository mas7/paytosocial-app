import { render, screen } from '@testing-library/react';

import NotFound from '@/app/not-found';

it('renders the modern professional not-found actions', () => {
  render(<NotFound />);

  expect(screen.getByText('404')).toBeVisible();
  expect(screen.getByRole('heading', { name: "This page didn't publish." })).toBeVisible();
  expect(screen.getByRole('link', { name: 'Go to dashboard' })).toHaveAttribute(
    'href',
    '/dashboard'
  );
  expect(screen.getByRole('link', { name: 'Contact support' })).toHaveAttribute('href', '/contact');
});
