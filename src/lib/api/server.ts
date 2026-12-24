import { cookies, headers } from 'next/headers';

import type { CurrentUser, Resource } from './contracts';
import { ApiError } from './errors';

/**
 * Server-side client for the Laravel API, for Server Components and route
 * handlers. It calls the internal API URL and forwards only what Laravel
 * needs to recognise the signed-in user: the session and XSRF cookies, the
 * request ID, and the frontend origin (so Sanctum treats the call as a
 * first-party request). Other cookies and incoming headers are never sent.
 */

const XSRF_COOKIE = 'XSRF-TOKEN';

function apiUrl(): string {
  return (process.env.API_URL ?? process.env.NEXT_PUBLIC_API_URL ?? 'http://localhost:8000').replace(/\/$/, '');
}

function frontendUrl(): string {
  return (process.env.NEXT_PUBLIC_APP_URL ?? 'http://localhost:3000').replace(/\/$/, '');
}

function sessionCookieName(): string {
  return process.env.LARAVEL_SESSION_COOKIE ?? 'paytosocial-session';
}

interface ServerRequestInit {
  method?: 'GET' | 'POST' | 'PUT' | 'PATCH' | 'DELETE';
  body?: unknown;
}

export async function apiServer<T = unknown>(path: string, init: ServerRequestInit = {}): Promise<T> {
  const method = init.method ?? 'GET';
  const cookieStore = await cookies();
  const incoming = await headers();
  const forwarded = cookieStore.getAll().filter(({ name }) => name === sessionCookieName() || name === XSRF_COOKIE);

  const requestHeaders: Record<string, string> = {
    Accept: 'application/json',
    Cookie: forwarded.map(({ name, value }) => `${name}=${value}`).join('; '),
    Origin: frontendUrl(),
    Referer: `${frontendUrl()}/`,
  };

  const requestId = incoming.get('x-request-id');
  if (requestId) requestHeaders['X-Request-ID'] = requestId;

  if (init.body !== undefined) requestHeaders['Content-Type'] = 'application/json';

  const xsrf = forwarded.find(({ name }) => name === XSRF_COOKIE);
  if (method !== 'GET' && xsrf) requestHeaders['X-XSRF-TOKEN'] = decodeURIComponent(xsrf.value);

  let response: Response;
  try {
    response = await fetch(`${apiUrl()}${path}`, {
      method,
      headers: requestHeaders,
      body: init.body === undefined ? undefined : JSON.stringify(init.body),
      cache: 'no-store',
    });
  } catch {
    throw ApiError.network();
  }

  if (!response.ok) throw await ApiError.fromResponse(response);
  if (response.status === 204) return undefined as T;

  return (await response.json()) as T;
}

/** The signed-in user, or null when the session is missing or expired. */
export async function getCurrentUser(): Promise<CurrentUser | null> {
  try {
    return (await apiServer<Resource<CurrentUser>>('/api/v1/me')).data;
  } catch (error) {
    if (error instanceof ApiError && error.status === 401) return null;
    throw error;
  }
}
