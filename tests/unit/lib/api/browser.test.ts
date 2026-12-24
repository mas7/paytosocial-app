/**
 * @jest-environment jsdom
 */
import type { ApiError } from '@/lib/api/errors';

const fetchMock = global.fetch as jest.Mock;

function json(body: unknown, status = 200): Response {
  return new Response(JSON.stringify(body), { status, headers: { 'Content-Type': 'application/json' } });
}

function clearCookies(): void {
  document.cookie.split(';').forEach((cookie) => {
    const name = cookie.split('=')[0]?.trim();
    if (name) document.cookie = `${name}=; expires=Thu, 01 Jan 1970 00:00:00 GMT; path=/`;
  });
}

async function loadClient() {
  let client!: typeof import('@/lib/api/browser');
  await jest.isolateModulesAsync(async () => {
    client = await import('@/lib/api/browser');
  });
  return client.apiBrowser;
}

beforeEach(() => {
  clearCookies();
  fetchMock.mockReset();
  process.env.NEXT_PUBLIC_API_URL = 'http://api.test';
  process.env.API_URL = 'http://backend-internal:8000';
});

it('reads with credentials and JSON headers, without asking for a CSRF cookie', async () => {
  fetchMock.mockResolvedValue(json({ success: true, data: { id: 'w1' } }));

  const body = await (await loadClient()).get('/api/v1/workspaces');

  expect(body).toEqual({ success: true, data: { id: 'w1' } });
  expect(fetchMock).toHaveBeenCalledTimes(1);
  const [url, init] = fetchMock.mock.calls[0];
  expect(url).toBe('http://api.test/api/v1/workspaces');
  expect(init.credentials).toBe('include');
  expect(init.headers).toMatchObject({ Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' });
});

it('gets the Sanctum CSRF cookie once before mutations and sends it back', async () => {
  fetchMock.mockImplementation(async (url: string) => {
    if (url.endsWith('/sanctum/csrf-cookie')) {
      document.cookie = 'XSRF-TOKEN=abc%3D123; path=/';
      return new Response(null, { status: 204 });
    }
    return json({ success: true });
  });
  const api = await loadClient();

  await api.post('/api/v1/workspaces', { name: 'Acme' });
  await api.patch('/api/v1/workspaces/w1', { name: 'Acme 2' });

  const urls = fetchMock.mock.calls.map(([url]) => url);
  expect(urls).toEqual(['http://api.test/sanctum/csrf-cookie', 'http://api.test/api/v1/workspaces', 'http://api.test/api/v1/workspaces/w1']);
  const [, postInit] = fetchMock.mock.calls[1];
  expect(postInit.method).toBe('POST');
  expect(postInit.headers).toMatchObject({ 'X-XSRF-TOKEN': 'abc=123', 'Content-Type': 'application/json' });
  expect(postInit.body).toBe(JSON.stringify({ name: 'Acme' }));
});

it('refreshes the CSRF cookie and retries once when Laravel answers 419', async () => {
  document.cookie = 'XSRF-TOKEN=stale; path=/';
  let attempts = 0;
  fetchMock.mockImplementation(async (url: string) => {
    if (url.endsWith('/sanctum/csrf-cookie')) {
      document.cookie = 'XSRF-TOKEN=fresh; path=/';
      return new Response(null, { status: 204 });
    }
    attempts += 1;
    return attempts === 1 ? json({ message: 'CSRF token mismatch.' }, 419) : json({ success: true });
  });

  await (await loadClient()).delete('/api/v1/workspaces/w1');

  expect(attempts).toBe(2);
  expect(fetchMock.mock.calls[2][1].headers['X-XSRF-TOKEN']).toBe('fresh');
});

it('turns the error envelope into an ApiError', async () => {
  document.cookie = 'XSRF-TOKEN=t; path=/';
  fetchMock.mockResolvedValue(json({
    error: { type: 'validation_error', message: 'The given data was invalid.', code: 'VALIDATION_FAILED', request_id: 'req_1', details: { errors: { email: ['That email is taken.'] } } },
  }, 422));

  const error = await (await loadClient()).post('/register', {}).catch((e: unknown) => e);

  // isolateModules loads its own copy of the errors module, so compare by name.
  expect((error as Error).name).toBe('ApiError');
  expect(error).toMatchObject({ status: 422, code: 'VALIDATION_FAILED', type: 'validation_error', requestId: 'req_1', fieldErrors: { email: ['That email is taken.'] } });
  expect((error as ApiError).firstFieldError()).toBe('That email is taken.');
});

it('reports a network failure as an ApiError with status 0', async () => {
  fetchMock.mockRejectedValue(new TypeError('Failed to fetch'));

  const error = await (await loadClient()).get('/api/v1/me').catch((e: unknown) => e);

  expect(error).toMatchObject({ status: 0, code: 'NETWORK_ERROR' });
});

it('sends files as multipart without forcing a JSON content type', async () => {
  document.cookie = 'XSRF-TOKEN=t; path=/';
  fetchMock.mockResolvedValue(json({ success: true }));
  const form = new FormData();
  form.append('files[]', new Blob(['x']), 'a.png');

  await (await loadClient()).post('/api/v1/workspaces/w1/media', form);

  const [, init] = fetchMock.mock.calls[0];
  expect(init.body).toBe(form);
  expect(init.headers['Content-Type']).toBeUndefined();
});

it('only ever uses the public API URL in the browser', async () => {
  fetchMock.mockResolvedValue(json({}));

  await (await loadClient()).get('/api/v1/me');

  expect(fetchMock.mock.calls[0][0]).not.toContain('backend-internal');
});

describe('upload', () => {
  type Sent = { method: string; url: string; headers: Record<string, string>; withCredentials: boolean; body: unknown };
  let sent: Sent[];
  let respond: (xhr: FakeXhr) => void;

  class FakeXhr {
    status = 0;
    responseText = '';
    withCredentials = false;
    upload: { onprogress?: (event: { lengthComputable: boolean; loaded: number; total: number }) => void } = {};
    onload?: () => void;
    onerror?: () => void;
    private request: Partial<Sent> = { headers: {} };
    open(method: string, url: string) {
      this.request.method = method;
      this.request.url = url;
    }
    setRequestHeader(name: string, value: string) {
      this.request.headers![name] = value;
    }
    send(body: unknown) {
      sent.push({ ...(this.request as Sent), withCredentials: this.withCredentials, body });
      respond(this);
    }
  }

  beforeEach(() => {
    sent = [];
    Object.defineProperty(global, 'XMLHttpRequest', { configurable: true, value: FakeXhr });
    fetchMock.mockImplementation(async () => {
      document.cookie = 'XSRF-TOKEN=tok; path=/';
      return new Response(null, { status: 204 });
    });
  });

  it('posts the form with credentials and CSRF header, reporting progress', async () => {
    respond = (xhr) => {
      xhr.upload.onprogress?.({ lengthComputable: true, loaded: 5, total: 10 });
      xhr.status = 200;
      xhr.responseText = JSON.stringify({ success: true, data: { files: [{ url: 'https://cdn.test/a.png' }] } });
      xhr.onload?.();
    };
    const progress = jest.fn();
    const form = new FormData();

    const body = await (await loadClient()).upload('/api/v1/workspaces/w1/media', form, progress);

    expect(body).toEqual({ success: true, data: { files: [{ url: 'https://cdn.test/a.png' }] } });
    expect(fetchMock.mock.calls[0][0]).toBe('http://api.test/sanctum/csrf-cookie');
    expect(sent[0]).toMatchObject({
      method: 'POST',
      url: 'http://api.test/api/v1/workspaces/w1/media',
      withCredentials: true,
      headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-XSRF-TOKEN': 'tok' },
      body: form,
    });
    expect(progress).toHaveBeenCalledWith(50);
  });

  it('turns an error response into an ApiError', async () => {
    respond = (xhr) => {
      xhr.status = 422;
      xhr.responseText = JSON.stringify({ error: { type: 'validation_error', message: 'Too big.', code: 'VALIDATION_ERROR', details: { errors: { 'files.0': ['The file is too large.'] } } } });
      xhr.onload?.();
    };

    const error = await (await loadClient()).upload('/api/v1/workspaces/w1/media', new FormData()).catch((e: ApiError) => e);

    expect(error).toMatchObject({ name: 'ApiError', status: 422 });
    expect((error as ApiError).firstFieldError()).toBe('The file is too large.');
  });

  it('reports a network failure', async () => {
    respond = (xhr) => xhr.onerror?.();

    const error = await (await loadClient()).upload('/api/v1/workspaces/w1/media', new FormData()).catch((e: ApiError) => e);

    expect(error).toMatchObject({ status: 0, code: 'NETWORK_ERROR' });
  });
});

describe('when the session ends', () => {
  async function loadModule() {
    let client!: typeof import('@/lib/api/browser');
    await jest.isolateModulesAsync(async () => {
      client = await import('@/lib/api/browser');
    });
    return client;
  }

  const unauthenticated = () =>
    json({ error: { type: 'authentication_error', message: 'Unauthenticated.', code: 'UNAUTHENTICATED', request_id: 'req_1' } }, 401);

  it('tells the registered handler about a 401 UNAUTHENTICATED and still rejects', async () => {
    fetchMock.mockResolvedValue(unauthenticated());
    const { apiBrowser, onSessionEnded } = await loadModule();
    const ended = jest.fn();
    onSessionEnded(ended);

    const error = await apiBrowser.get('/api/v1/me').catch((e: ApiError) => e);

    expect(error).toMatchObject({ name: 'ApiError', status: 401, code: 'UNAUTHENTICATED' });
    expect(ended).toHaveBeenCalledTimes(1);
  });

  it('ignores other 401s, such as an expired social account token', async () => {
    fetchMock.mockResolvedValue(
      json({ error: { type: 'authentication_error', message: 'Expired.', code: 'PLATFORM_AUTHENTICATION_EXPIRED' } }, 401)
    );
    const { apiBrowser, onSessionEnded } = await loadModule();
    const ended = jest.fn();
    onSessionEnded(ended);

    await expect(apiBrowser.get('/api/v1/workspaces/w1/social-accounts')).rejects.toMatchObject({ status: 401 });
    expect(ended).not.toHaveBeenCalled();
  });

  it('stops calling a handler once it is removed', async () => {
    fetchMock.mockImplementation(async () => unauthenticated());
    const { apiBrowser, onSessionEnded } = await loadModule();
    const ended = jest.fn();
    const remove = onSessionEnded(ended);
    remove();

    await expect(apiBrowser.get('/api/v1/me')).rejects.toMatchObject({ status: 401 });
    expect(ended).not.toHaveBeenCalled();
  });
});
