import { act, render, screen } from '@testing-library/react';

import HeroPlan from '@/components/sections/HeroPlan';

let frame: FrameRequestCallback;
let now = 0;
let reducedMotion = false;

beforeEach(() => {
  now = 0;
  reducedMotion = false;
  jest.spyOn(performance, 'now').mockImplementation(() => now);
  window.matchMedia = jest.fn().mockImplementation(() => ({
    matches: reducedMotion,
    addEventListener: jest.fn(),
    removeEventListener: jest.fn(),
  }));
  global.requestAnimationFrame = jest.fn((callback) => {
    frame = callback;
    return 1;
  });
  global.cancelAnimationFrame = jest.fn();
  global.IntersectionObserver = class {
    constructor(callback: IntersectionObserverCallback) {
      callback([{ isIntersecting: true } as IntersectionObserverEntry], this);
    }
    disconnect() {}
    observe() {}
    takeRecords() {
      return [];
    }
    unobserve() {}
    root = null;
    rootMargin = '';
    thresholds = [];
  };
  global.ResizeObserver = class {
    constructor(callback: ResizeObserverCallback) {
      callback([], this);
    }
    disconnect() {}
    observe() {}
    unobserve() {}
  };
  Object.defineProperty(document, 'visibilityState', { configurable: true, value: 'visible' });
});

afterEach(() => jest.restoreAllMocks());

it('shows the finale immediately for reduced motion', () => {
  reducedMotion = true;
  render(<HeroPlan />);

  act(() => frame(now));

  expect(screen.getByRole('heading', { name: "Describe it. It's done." })).toBeVisible();
});

it('keeps the primary action available', () => {
  render(<HeroPlan />);

  expect(screen.getAllByRole('link', { name: 'Start for free' })).toEqual(
    expect.arrayContaining([expect.objectContaining({ pathname: '/auth/sign-up' })])
  );
});

it('does not advance while the document is hidden', () => {
  render(<HeroPlan />);
  Object.defineProperty(document, 'visibilityState', { configurable: true, value: 'hidden' });
  document.dispatchEvent(new Event('visibilitychange'));
  now = 40_000;

  act(() => frame(now));

  Object.defineProperty(document, 'visibilityState', { configurable: true, value: 'visible' });
  document.dispatchEvent(new Event('visibilitychange'));
  now = 41_000;
  act(() => frame(now));

  expect(screen.getByRole('heading', { name: "Describe it. It's done." })).not.toBeVisible();
});
