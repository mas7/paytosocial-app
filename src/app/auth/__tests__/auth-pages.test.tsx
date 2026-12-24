import { useRouter, useSearchParams } from 'next/navigation';

import { render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';

import ForgotPasswordPage from '@/app/auth/forgot-password/page';
import ResetPasswordPage from '@/app/auth/reset-password/page';
import SignInPage from '@/app/auth/sign-in/page';
import SignUpPage from '@/app/auth/sign-up/page';
import { authClient } from '@/lib/auth-client';

jest.mock('@/lib/auth-client', () => ({
  authClient: {
    signIn: { email: jest.fn() },
    signUp: { email: jest.fn() },
    requestPasswordReset: jest.fn(),
    resetPassword: jest.fn(),
  },
}));

const push = jest.fn();
const signIn = authClient.signIn.email as jest.Mock;
const signUp = authClient.signUp.email as jest.Mock;

beforeEach(() => {
  (useRouter as jest.Mock).mockReturnValue({ push });
  (useSearchParams as jest.Mock).mockReturnValue(new URLSearchParams());
});

it.each(['//evil.example', '/\\evil.example', 'https://evil.example'])('rejects the off-site callback %s', async (callbackUrl) => {
  (useSearchParams as jest.Mock).mockReturnValue(new URLSearchParams({ callbackUrl }));
  signIn.mockResolvedValue({ error: null });
  render(<SignInPage />);

  await userEvent.type(screen.getByLabelText('Email'), 'tom@example.com');
  await userEvent.type(screen.getByLabelText('Password'), 'secret123');
  await userEvent.click(screen.getByRole('button', { name: 'Sign in' }));

  expect(push).toHaveBeenCalledWith('/dashboard');
});

it('submits the required sign-up identity', async () => {
  signUp.mockResolvedValue({ error: null });
  render(<SignUpPage />);

  await userEvent.type(screen.getByLabelText('Your name'), 'Tom Merritt');
  await userEvent.type(screen.getByLabelText('Work email'), 'tom@acme.test');
  await userEvent.type(screen.getByLabelText('Password'), 'Secret123!');
  await userEvent.click(screen.getByRole('button', { name: 'Create account' }));

  expect(signUp).toHaveBeenCalledWith({
    name: 'Tom Merritt',
    email: 'tom@acme.test',
    password: 'Secret123!',
  });
});

it('returns a new account to the invitation it came from', async () => {
  (useSearchParams as jest.Mock).mockReturnValue(new URLSearchParams('callbackUrl=/invite/tok123'));
  signUp.mockResolvedValue({ error: null });
  render(<SignUpPage />);

  await userEvent.type(screen.getByLabelText('Your name'), 'Tom Merritt');
  await userEvent.type(screen.getByLabelText('Work email'), 'tom@acme.test');
  await userEvent.type(screen.getByLabelText('Password'), 'Secret123!');
  await userEvent.click(screen.getByRole('button', { name: 'Create account' }));

  expect(push).toHaveBeenCalledWith('/invite/tok123');
});

it('ignores an off-site callback after sign-up', async () => {
  (useSearchParams as jest.Mock).mockReturnValue(new URLSearchParams('callbackUrl=//evil.example'));
  signUp.mockResolvedValue({ error: null });
  render(<SignUpPage />);

  await userEvent.type(screen.getByLabelText('Your name'), 'Tom Merritt');
  await userEvent.type(screen.getByLabelText('Work email'), 'tom@acme.test');
  await userEvent.type(screen.getByLabelText('Password'), 'Secret123!');
  await userEvent.click(screen.getByRole('button', { name: 'Create account' }));

  expect(push).toHaveBeenCalledWith('/dashboard');
});

it('keeps the callback when switching between sign-in and sign-up', () => {
  (useSearchParams as jest.Mock).mockReturnValue(new URLSearchParams('callbackUrl=/invite/tok123'));
  const { unmount } = render(<SignInPage />);
  expect(screen.getByRole('link', { name: 'Create an account' })).toHaveAttribute('href', '/auth/sign-up?callbackUrl=%2Finvite%2Ftok123');
  unmount();

  render(<SignUpPage />);
  expect(screen.getByRole('link', { name: 'Sign in' })).toHaveAttribute('href', '/auth/sign-in?callbackUrl=%2Finvite%2Ftok123');
});

it('disables repeated sign-in submission while busy', async () => {
  signIn.mockReturnValue(new Promise(() => {}));
  render(<SignInPage />);

  await userEvent.type(screen.getByLabelText('Email'), 'tom@example.com');
  await userEvent.type(screen.getByLabelText('Password'), 'secret123');
  const submit = screen.getByRole('button', { name: 'Sign in' });
  await userEvent.click(submit);
  await userEvent.click(submit);

  expect(signIn).toHaveBeenCalledTimes(1);
  expect(screen.getByRole('button', { name: 'Signing in' })).toBeDisabled();
});

it('announces authentication errors', async () => {
  signIn.mockResolvedValue({ error: { message: 'Invalid credentials' } });
  render(<SignInPage />);

  await userEvent.type(screen.getByLabelText('Email'), 'tom@example.com');
  await userEvent.type(screen.getByLabelText('Password'), 'wrong-pass');
  await userEvent.click(screen.getByRole('button', { name: 'Sign in' }));

  expect(await screen.findByRole('alert')).toHaveTextContent('Invalid credentials');
});

const requestReset = authClient.requestPasswordReset as jest.Mock;
const resetPassword = authClient.resetPassword as jest.Mock;

it('links sign-in to the forgotten-password page', () => {
  render(<SignInPage />);

  expect(screen.getByRole('link', { name: 'Forgot password?' })).toHaveAttribute('href', '/auth/forgot-password');
});

it('confirms a reset request the same way whether or not the email has an account', async () => {
  requestReset.mockResolvedValue({ error: { status: 422, message: "We can't find a user with that email address." } });
  render(<ForgotPasswordPage />);

  await userEvent.type(screen.getByLabelText('Email'), 'nobody@example.com');
  await userEvent.click(screen.getByRole('button', { name: 'Send reset link' }));

  expect(requestReset).toHaveBeenCalledWith({ email: 'nobody@example.com' });
  expect(await screen.findByText(/If an account uses nobody@example.com/)).toBeInTheDocument();
});

it('still reports rate limits on the reset request', async () => {
  requestReset.mockResolvedValue({ error: { status: 429, message: 'Too many attempts. Wait a minute and try again.' } });
  render(<ForgotPasswordPage />);

  await userEvent.type(screen.getByLabelText('Email'), 'tom@example.com');
  await userEvent.click(screen.getByRole('button', { name: 'Send reset link' }));

  expect(await screen.findByRole('alert')).toHaveTextContent('Too many attempts');
});

it('sets a new password with the token from the email link', async () => {
  (useSearchParams as jest.Mock).mockReturnValue(new URLSearchParams('token=tok123&email=tom%40example.com'));
  resetPassword.mockResolvedValue({ error: null });
  render(<ResetPasswordPage />);

  await userEvent.type(screen.getByLabelText('New password'), 'Brand-new-1');
  await userEvent.click(screen.getByRole('button', { name: 'Set new password' }));

  expect(resetPassword).toHaveBeenCalledWith({ token: 'tok123', email: 'tom@example.com', password: 'Brand-new-1' });
  expect(push).toHaveBeenCalledWith('/auth/sign-in?reset=1');
});

it('explains an incomplete reset link', () => {
  (useSearchParams as jest.Mock).mockReturnValue(new URLSearchParams('email=tom%40example.com'));
  render(<ResetPasswordPage />);

  expect(screen.getByRole('alert')).toHaveTextContent('This reset link is incomplete');
  expect(screen.getByRole('link', { name: 'Request a new link' })).toHaveAttribute('href', '/auth/forgot-password');
});

it('tells the user after a reset that they can sign in with the new password', () => {
  (useSearchParams as jest.Mock).mockReturnValue(new URLSearchParams('reset=1'));
  render(<SignInPage />);

  expect(screen.getByText('Your password was changed. Sign in with the new one.')).toBeInTheDocument();
});
