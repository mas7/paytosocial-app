import { safeCallbackUrl } from './callback';

it.each([
  ['/dashboard'],
  ['/invite/tok123'],
  ['/dashboard/posts?status=failed&page=2#top'],
])('keeps the path %s', (path) => {
  expect(safeCallbackUrl(path)).toBe(path);
});

it.each([
  [null],
  [''],
  ['dashboard'],
  ['https://evil.example'],
  ['javascript:alert(1)'],
  ['//evil.example'],
  ['/\\evil.example'],
  // The URL parser drops tabs and newlines, so these all become //evil.example.
  ['/\t/evil.example'],
  ['/\n/evil.example'],
  ['/\r/evil.example'],
  ['/\t\\evil.example'],
  // Dot segments collapse to a path that starts with two slashes.
  ['/.//evil.example'],
  ['/x/..//evil.example'],
  ['/%2e//evil.example'],
])('drops %j', (value) => {
  expect(safeCallbackUrl(value)).toBeNull();
});
