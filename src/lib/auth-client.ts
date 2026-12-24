import { apiBrowser } from '@/lib/api/browser';
import { ApiError } from '@/lib/api/errors';

/**
 * Authentication against Laravel Fortify, keeping the call shapes the auth
 * pages already use: every call resolves to { data, error } and never throws.
 */

export interface AuthError {
  status: number;
  code: string | null;
  message: string;
  fieldErrors: Record<string, string[]>;
}

export interface AuthResult<T> {
  data: T | null | undefined;
  error: AuthError | null;
}

function toAuthError(error: unknown): AuthError {
  if (!(error instanceof ApiError)) {
    return { status: 0, code: null, message: 'Something went wrong. Try again.', fieldErrors: {} };
  }

  const message =
    error.status === 0
      ? "We couldn't reach PayToSocial. Check your connection and try again."
      : error.status === 429
        ? 'Too many attempts. Wait a minute and try again.'
        : (error.firstFieldError() ?? error.message);

  return { status: error.status, code: error.code, message, fieldErrors: error.fieldErrors };
}

async function attempt<T>(call: () => Promise<T>): Promise<AuthResult<T>> {
  try {
    return { data: await call(), error: null };
  } catch (error) {
    return { data: null, error: toAuthError(error) };
  }
}

export const authClient = {
  signIn: {
    email: ({ email, password, remember = true }: { email: string; password: string; remember?: boolean }) =>
      attempt(() => apiBrowser.post<{ two_factor?: boolean }>('/login', { email, password, remember })),
  },
  signUp: {
    email: ({ email, password, name }: { email: string; password: string; name: string }) =>
      attempt(() => apiBrowser.post('/register', { name, email, password, password_confirmation: password })),
  },
  signOut: () => attempt(() => apiBrowser.post<void>('/logout')),
  /** Fortify keeps the current session and signs out other sessions when the password changes. */
  changePassword: ({ currentPassword, newPassword }: { currentPassword: string; newPassword: string; revokeOtherSessions?: boolean }) =>
    attempt(() =>
      apiBrowser.put('/user/password', { current_password: currentPassword, password: newPassword, password_confirmation: newPassword }),
    ),
  requestPasswordReset: ({ email }: { email: string }) => attempt(() => apiBrowser.post('/forgot-password', { email })),
  resetPassword: ({ token, email, password }: { token: string; email: string; password: string }) =>
    attempt(() => apiBrowser.post('/reset-password', { token, email, password, password_confirmation: password })),
};
