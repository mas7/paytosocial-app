/** @jest-environment node */

import { readFile } from 'node:fs/promises';

test('the frontend runs without a database of its own', async () => {
  const [devCompose, packageSource] = await Promise.all([
    readFile('compose.yaml', 'utf8'),
    readFile('package.json', 'utf8'),
  ]);
  const pkg = JSON.parse(packageSource) as { scripts: Record<string, string>; dependencies: Record<string, string> };
  const appService = devCompose.slice(devCompose.indexOf('\n  app:'), devCompose.indexOf('\n  backend-db:'));

  expect(appService).not.toMatch(/DATABASE_URL|DATABASE_PROVIDER|db:migrate|db:seed/);
  expect(devCompose).not.toMatch(/^ {2}db:/m);
  expect(Object.keys(pkg.scripts).filter((name) => name.startsWith('db:'))).toEqual([]);
  expect(Object.keys(pkg.dependencies)).not.toEqual(
    expect.arrayContaining([expect.stringMatching(/^(drizzle-orm|better-auth|better-sqlite3|postgres|mysql2|stripe)$/)])
  );
});
