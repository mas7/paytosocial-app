import { render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';

import ContactForm from '@/app/contact/ContactForm';
import { apiBrowser } from '@/lib/api/browser';
import { ApiError } from '@/lib/api/errors';

jest.mock('@/lib/api/browser', () => ({ apiBrowser: { post: jest.fn() } }));
const post = apiBrowser.post as jest.Mock;

beforeAll(() => {
  Element.prototype.scrollIntoView = jest.fn();
});

beforeEach(() => jest.clearAllMocks());

async function fill() {
  await userEvent.type(screen.getByLabelText('Name'), 'Tom');
  await userEvent.type(screen.getByLabelText('Email'), 'tom@example.com');
  await userEvent.click(screen.getByRole('combobox'));
  await userEvent.click(screen.getByRole('option', { name: /Technical support/ }));
  await userEvent.type(screen.getByLabelText(/Message/), 'A post failed on Friday morning.');
}

it('sends the message to the Laravel contact endpoint', async () => {
  post.mockResolvedValue({ success: true });
  render(<ContactForm />);

  await fill();
  await userEvent.click(screen.getByRole('button', { name: /Send/ }));

  expect(post).toHaveBeenCalledWith('/api/v1/contact', {
    name: 'Tom',
    email: 'tom@example.com',
    topic: 'support',
    message: 'A post failed on Friday morning.',
  });
  expect(await screen.findByText('Message sent.')).toBeVisible();
});

it('shows the first validation message, and a fallback when the API is unreachable', async () => {
  post
    .mockRejectedValueOnce(new ApiError(422, 'The given data was invalid.', null, 'validation_error', null, { message: ['The message field must be at least 10 characters.'] }))
    .mockRejectedValueOnce(ApiError.network());
  render(<ContactForm />);

  await fill();
  await userEvent.click(screen.getByRole('button', { name: /Send/ }));
  expect(await screen.findByText('The message field must be at least 10 characters.')).toBeVisible();

  await userEvent.click(screen.getByRole('button', { name: /Send/ }));
  expect(await screen.findByText(/Email support@paytosocial.com directly/)).toBeVisible();
});
