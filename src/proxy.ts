import { type NextRequest, NextResponse } from 'next/server';

// ============================================
// AUTH GATE
// ============================================
// Signed-in users carry Laravel's session cookie (set by the API on the
// shared domain). This only checks that the cookie exists; the API decides
// whether the session is valid on every request.

// Paths that are always public (no auth required).
// Patterns are matched against the full pathname.
const PUBLIC_PATTERNS = [
  /^\/$/, // landing page
  /^\/auth(\/.*)?$/, // /auth/sign-in, /auth/sign-up, /auth/forgot-password, /auth/reset-password
  /^\/api\/health$/, // liveness for the Docker HEALTHCHECK
  /^\/about$/, // static marketing pages
  /^\/contact$/,
  /^\/privacy$/,
  /^\/terms$/,
  /^\/design-system$/, // living component gallery
];

function isPublic(pathname: string): boolean {
  return PUBLIC_PATTERNS.some((pattern) => pattern.test(pathname));
}

export default function middleware(request: NextRequest) {
  const { pathname } = request.nextUrl;

  // Always allow public paths
  if (isPublic(pathname)) {
    return NextResponse.next();
  }

  if (request.cookies.has(process.env.LARAVEL_SESSION_COOKIE ?? 'paytosocial-session')) {
    // Authenticated — allow through
    return NextResponse.next();
  }

  // Not authenticated — redirect to sign-in
  const signInUrl = new URL('/auth/sign-in', request.url);
  signInUrl.searchParams.set('callbackUrl', request.nextUrl.pathname + request.nextUrl.search);
  return NextResponse.redirect(signInUrl);
}

// ============================================
// MIDDLEWARE CONFIG
// ============================================

export const config = {
  matcher: ['/dashboard/:path*', '/admin/:path*', '/api/:path*'],
};
