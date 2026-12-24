/**
 * @jest-environment node
 */
import { NextRequest } from 'next/server';

import middleware from '@/proxy';


function visit(path: string, cookie?: string): Response {
  const request = new NextRequest(new URL(path, 'http://app.test'), { headers: cookie ? { cookie } : {} });

  return middleware(request);
}

beforeEach(() => {
  delete process.env.LARAVEL_SESSION_COOKIE;
});

it('sends visitors without a Laravel session to sign-in, keeping where they were going', () => {
  const response = visit('/dashboard/posts?status=failed');

  expect(response.status).toBe(307);
  expect(response.headers.get('location')).toBe('http://app.test/auth/sign-in?callbackUrl=%2Fdashboard%2Fposts%3Fstatus%3Dfailed');
});

it('lets a request with the Laravel session cookie through', () => {
  expect(visit('/dashboard', 'paytosocial-session=abc').headers.get('location')).toBeNull();
});

it('ignores the old Better Auth cookie', () => {
  expect(visit('/dashboard', 'better-auth.session_token=abc').status).toBe(307);
});

it('honours a custom session cookie name', () => {
  process.env.LARAVEL_SESSION_COOKIE = 'pts_session';

  expect(visit('/admin/operations', 'pts_session=abc').headers.get('location')).toBeNull();
});

it('keeps public pages public', () => {
  for (const path of ['/', '/auth/sign-in', '/auth/forgot-password', '/auth/reset-password', '/about', '/contact', '/privacy', '/terms']) {
    expect(visit(path).headers.get('location')).toBeNull();
  }
});

it('keeps only the liveness check public under /api', () => {
  expect(visit('/api/health').headers.get('location')).toBeNull();
  for (const path of ['/api/cron/publish-posts', '/api/webhooks/stripe', '/api/contact']) {
    expect(visit(path).status).toBe(307);
  }
});
