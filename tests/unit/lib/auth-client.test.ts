/**
 * @jest-environment jsdom
 */
import { apiBrowser } from '@/lib/api/browser';
import { ApiError } from '@/lib/api/errors';
import { authClient } from '@/lib/auth-client';

jest.mock('@/lib/api/browser', () => ({ apiBrowser: { post: jest.fn(), put: jest.fn() } }));

const post = apiBrowser.post as jest.Mock;
const put = apiBrowser.put as jest.Mock;

beforeEach(() => {
  post.mockReset();
  put.mockReset();
});

it('signs in through Fortify and returns no error', async () => {
  post.mockResolvedValue({ two_factor: false });

  await expect(authClient.signIn.email({ email: 'a@b.test', password: 'secret123' })).resolves.toEqual({ data: { two_factor: false }, error: null });
  expect(post).toHaveBeenCalledWith('/login', { email: 'a@b.test', password: 'secret123', remember: true });
});

it('registers with a password confirmation, keeping the old call shape', async () => {
  post.mockResolvedValue(undefined);

  await authClient.signUp.email({ email: 'a@b.test', password: 'secret123', name: 'Ada' });

  expect(post).toHaveBeenCalledWith('/register', { name: 'Ada', email: 'a@b.test', password: 'secret123', password_confirmation: 'secret123' });
});

it('maps Laravel validation errors to the first field message', async () => {
  post.mockRejectedValue(new ApiError(422, 'The given data was invalid.', 'VALIDATION_FAILED', 'validation_error', 'req_1', { email: ['These credentials do not match our records.'] }));

  const { error } = await authClient.signIn.email({ email: 'a@b.test', password: 'wrong' });

  expect(error).toMatchObject({ status: 422, message: 'These credentials do not match our records.', fieldErrors: { email: ['These credentials do not match our records.'] } });
});

it('explains rate limiting and lost connections in plain words', async () => {
  post.mockRejectedValueOnce(new ApiError(429, 'Too Many Attempts.', 'RATE_LIMITED', 'rate_limit_error', null, {}));
  post.mockRejectedValueOnce(new ApiError(0, 'Network error', 'NETWORK_ERROR', null, null, {}));

  expect((await authClient.signIn.email({ email: 'a@b.test', password: 'x' })).error?.message).toBe('Too many attempts. Wait a minute and try again.');
  expect((await authClient.signIn.email({ email: 'a@b.test', password: 'x' })).error?.message).toBe("We couldn't reach PayToSocial. Check your connection and try again.");
});

it('signs out', async () => {
  post.mockResolvedValue(undefined);

  await expect(authClient.signOut()).resolves.toEqual({ data: undefined, error: null });
  expect(post).toHaveBeenCalledWith('/logout');
});

it('changes the password with the Fortify field names', async () => {
  put.mockResolvedValue(undefined);

  await authClient.changePassword({ currentPassword: 'old-pass-1', newPassword: 'new-pass-12', revokeOtherSessions: true });

  expect(put).toHaveBeenCalledWith('/user/password', { current_password: 'old-pass-1', password: 'new-pass-12', password_confirmation: 'new-pass-12' });
});

it('requests and completes a password reset', async () => {
  post.mockResolvedValue({ message: 'sent' });

  await authClient.requestPasswordReset({ email: 'a@b.test' });
  await authClient.resetPassword({ token: 'tok', email: 'a@b.test', password: 'new-pass-12' });

  expect(post).toHaveBeenNthCalledWith(1, '/forgot-password', { email: 'a@b.test' });
  expect(post).toHaveBeenNthCalledWith(2, '/reset-password', { token: 'tok', email: 'a@b.test', password: 'new-pass-12', password_confirmation: 'new-pass-12' });
});
