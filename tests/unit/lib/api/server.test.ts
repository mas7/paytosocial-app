/**
 * @jest-environment node
 */
import { cookies, headers } from 'next/headers';

import { ApiError } from '@/lib/api/errors';
import { apiServer, getCurrentUser } from '@/lib/api/server';

jest.mock('next/headers', () => ({ cookies: jest.fn(), headers: jest.fn() }));

const fetchMock = jest.fn();

function json(body: unknown, status = 200): Response {
  return new Response(JSON.stringify(body), { status, headers: { 'Content-Type': 'application/json' } });
}

beforeEach(() => {
  global.fetch = fetchMock as unknown as typeof fetch;
  fetchMock.mockReset();
  process.env.API_URL = 'http://backend-internal:8000';
  process.env.NEXT_PUBLIC_API_URL = 'http://api.test';
  process.env.NEXT_PUBLIC_APP_URL = 'http://app.test';
  delete process.env.LARAVEL_SESSION_COOKIE;
  (cookies as jest.Mock).mockResolvedValue({
    getAll: () => [
      { name: 'paytosocial-session', value: 'sess%3D1' },
      { name: 'XSRF-TOKEN', value: 'tok%3D2' },
      { name: '_ga', value: 'GA1.1' },
      { name: 'activeWorkspaceId', value: 'w1' },
    ],
  });
  (headers as jest.Mock).mockResolvedValue(new Headers({
    'x-request-id': 'req_42',
    authorization: 'Bearer leak',
    'x-forwarded-for': '10.0.0.1',
    cookie: 'everything=1',
  }));
});

it('calls the internal API URL with only the Laravel cookies, the request ID, and the frontend origin', async () => {
  fetchMock.mockResolvedValue(json({ success: true, data: { posts: [] } }));

  await apiServer('/api/v1/workspaces/w1/posts');

  const [url, init] = fetchMock.mock.calls[0];
  expect(url).toBe('http://backend-internal:8000/api/v1/workspaces/w1/posts');
  expect(init.cache).toBe('no-store');
  expect(init.headers).toEqual({
    Accept: 'application/json',
    Cookie: 'paytosocial-session=sess%3D1; XSRF-TOKEN=tok%3D2',
    Origin: 'http://app.test',
    Referer: 'http://app.test/',
    'X-Request-ID': 'req_42',
  });
});

it('sends the XSRF token on server-side mutations', async () => {
  fetchMock.mockResolvedValue(json({ success: true }));

  await apiServer('/api/v1/workspaces', { method: 'POST', body: { name: 'Acme' } });

  const [, init] = fetchMock.mock.calls[0];
  expect(init.method).toBe('POST');
  expect(init.body).toBe(JSON.stringify({ name: 'Acme' }));
  expect(init.headers).toMatchObject({ 'X-XSRF-TOKEN': 'tok=2', 'Content-Type': 'application/json' });
});

it('throws ApiError with the envelope details', async () => {
  fetchMock.mockResolvedValue(json({ error: { type: 'authorization_error', message: 'Forbidden', code: 'FORBIDDEN', request_id: 'req_9' } }, 403));

  await expect(apiServer('/api/v1/admin/users')).rejects.toMatchObject({ status: 403, code: 'FORBIDDEN', requestId: 'req_9' });
  await expect(apiServer('/api/v1/admin/users')).rejects.toBeInstanceOf(ApiError);
});

it('returns the signed-in user, or null when signed out', async () => {
  fetchMock.mockResolvedValueOnce(json({ data: { id: 'u1', email: 'a@b.test', name: 'Ada', image: null, emailVerified: true } }));
  fetchMock.mockResolvedValueOnce(json({ error: { type: 'authentication_error', message: 'Unauthenticated.', code: 'UNAUTHENTICATED' } }, 401));

  await expect(getCurrentUser()).resolves.toMatchObject({ id: 'u1', name: 'Ada' });
  await expect(getCurrentUser()).resolves.toBeNull();
});
