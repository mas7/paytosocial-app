/** Stands in for this site's origin, which the server render doesn't know. */
const HERE = 'http://this-site.invalid';

/**
 * The `callbackUrl` to return to after signing in or up, when it is a path on
 * this site. Anything else (`//host`, `/\host`, absolute URLs) is dropped so
 * the parameter can't be used as an open redirect. It is parsed the way the
 * browser will, because that drops tabs and collapses dot segments:
 * `/<tab>/host` and `/.//host` both mean `//host`.
 */
export function safeCallbackUrl(value: string | null): string | null {
  if (!value?.startsWith('/') || !URL.canParse(value, HERE)) return null;
  const { origin, pathname, search, hash } = new URL(value, HERE);
  return origin === HERE && !pathname.startsWith('//') ? pathname + search + hash : null;
}

/** An auth page link that keeps the callback, e.g. sign-in → sign-up. */
export function withCallback(path: string, callback: string | null): string {
  return callback ? `${path}?callbackUrl=${encodeURIComponent(callback)}` : path;
}
