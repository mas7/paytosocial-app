/** @jest-environment node */

import wrappedConfig from '../../next.config';

test('does not cache development assets', async () => {
  const config = (wrappedConfig as unknown as { default?: typeof wrappedConfig }).default ?? wrappedConfig;
  const rules = await config.headers?.();
  const assetRules = rules?.filter((rule) =>
    ['/static/:path*', '/_next/static/:path*', '/:path*.{jpg,jpeg,png,gif,webp,svg,ico}'].includes(rule.source)
  );

  expect(assetRules?.map((rule) => rule.headers.find((header) => header.key === 'Cache-Control')?.value)).toEqual([
    'no-store',
    'no-store',
    'no-store',
  ]);
});
