import { render } from '@testing-library/react';

import DesignSystemPage from '@/app/design-system/page';

it('has 25 unique rail targets with matching sections', () => {
  window.matchMedia = jest.fn().mockReturnValue({
    matches: false,
    addEventListener: jest.fn(),
    removeEventListener: jest.fn(),
  });
  const { container } = render(<DesignSystemPage />);
  const hrefs = [...container.querySelectorAll('nav a')].map((anchor) =>
    anchor.getAttribute('href')
  );
  const ids = [...container.querySelectorAll('main section')].map((section) => `#${section.id}`);

  expect(hrefs).toHaveLength(25);
  expect(new Set(hrefs).size).toBe(25);
  expect(new Set(ids).size).toBe(25);
  expect(ids).toEqual(hrefs);
});
