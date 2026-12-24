import { ApiError } from './errors';

/**
 * Browser client for the Laravel API. It talks to the public API URL with
 * Sanctum cookies: credentials are always sent, the CSRF cookie is fetched
 * before the first state-changing request, and a 419 (expired CSRF token)
 * is retried once with a fresh token. A 401 UNAUTHENTICATED (the session
 * has ended) is also reported to the `onSessionEnded` handler.
 */

type Method = 'GET' | 'POST' | 'PUT' | 'PATCH' | 'DELETE';

const XSRF_COOKIE = 'XSRF-TOKEN';

let sessionEndedHandler: (() => void) | null = null;

/**
 * Registers what happens when Laravel reports the session has ended (401 `UNAUTHENTICATED`, for example after
 * an impersonation is revoked). Other 401s, such as an expired social account token, have their own codes and
 * are left to the caller. The request still rejects. Returns a function that removes the handler.
 */
export function onSessionEnded(handler: () => void): () => void {
  sessionEndedHandler = handler;
  return () => {
    if (sessionEndedHandler === handler) sessionEndedHandler = null;
  };
}

async function failure(response: Response): Promise<ApiError> {
  const error = await ApiError.fromResponse(response);
  if (error.status === 401 && error.code === 'UNAUTHENTICATED') sessionEndedHandler?.();
  return error;
}

function apiUrl(): string {
  return (process.env.NEXT_PUBLIC_API_URL ?? 'http://localhost:8000').replace(/\/$/, '');
}

function xsrfToken(): string | null {
  const match = document.cookie.split('; ').find((cookie) => cookie.startsWith(`${XSRF_COOKIE}=`));
  return match ? decodeURIComponent(match.slice(XSRF_COOKIE.length + 1)) : null;
}

async function refreshCsrfCookie(): Promise<void> {
  await fetch(`${apiUrl()}/sanctum/csrf-cookie`, { credentials: 'include', headers: { Accept: 'application/json' } });
}

async function send(method: Method, path: string, body: unknown): Promise<Response> {
  const headers: Record<string, string> = { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' };
  const isForm = typeof FormData !== 'undefined' && body instanceof FormData;

  if (body !== undefined && !isForm) headers['Content-Type'] = 'application/json';

  const token = method === 'GET' ? null : xsrfToken();
  if (token) headers['X-XSRF-TOKEN'] = token;

  try {
    return await fetch(`${apiUrl()}${path}`, {
      method,
      headers,
      credentials: 'include',
      body: body === undefined ? undefined : isForm ? (body as FormData) : JSON.stringify(body),
    });
  } catch {
    throw ApiError.network();
  }
}

async function request<T>(method: Method, path: string, body?: unknown): Promise<T> {
  if (method !== 'GET' && !xsrfToken()) await refreshCsrfCookie();

  let response = await send(method, path, body);

  if (response.status === 419) {
    await refreshCsrfCookie();
    response = await send(method, path, body);
  }

  if (!response.ok) throw await failure(response);
  if (response.status === 204) return undefined as T;

  const text = await response.text();
  return (text === '' ? undefined : JSON.parse(text)) as T;
}

/** XHR rather than fetch, because only XHR reports upload progress. */
function sendForm(path: string, form: FormData, onProgress?: (percent: number) => void): Promise<{ status: number; text: string }> {
  return new Promise((resolve, reject) => {
    const xhr = new XMLHttpRequest();
    xhr.open('POST', `${apiUrl()}${path}`);
    xhr.withCredentials = true;
    xhr.setRequestHeader('Accept', 'application/json');
    xhr.setRequestHeader('X-Requested-With', 'XMLHttpRequest');
    const token = xsrfToken();
    if (token) xhr.setRequestHeader('X-XSRF-TOKEN', token);
    xhr.upload.onprogress = (event) => {
      if (event.lengthComputable) onProgress?.(Math.round((event.loaded / event.total) * 100));
    };
    xhr.onload = () => resolve({ status: xhr.status, text: xhr.responseText });
    xhr.onerror = () => reject(ApiError.network());
    xhr.send(form);
  });
}

async function upload<T>(path: string, form: FormData, onProgress?: (percent: number) => void): Promise<T> {
  if (!xsrfToken()) await refreshCsrfCookie();

  let result = await sendForm(path, form, onProgress);

  if (result.status === 419) {
    await refreshCsrfCookie();
    result = await sendForm(path, form, onProgress);
  }

  if (result.status < 200 || result.status >= 300) {
    throw await failure(new Response(result.text, { status: result.status }));
  }

  return (result.text === '' ? undefined : JSON.parse(result.text)) as T;
}

export const apiBrowser = {
  get: <T = unknown>(path: string) => request<T>('GET', path),
  post: <T = unknown>(path: string, body?: unknown) => request<T>('POST', path, body),
  put: <T = unknown>(path: string, body?: unknown) => request<T>('PUT', path, body),
  patch: <T = unknown>(path: string, body?: unknown) => request<T>('PATCH', path, body),
  delete: <T = unknown>(path: string, body?: unknown) => request<T>('DELETE', path, body),
  /** Multipart POST with upload progress (0–100). */
  upload: <T = unknown>(path: string, form: FormData, onProgress?: (percent: number) => void) =>
    upload<T>(path, form, onProgress),
};
