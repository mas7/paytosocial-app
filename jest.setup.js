// Polyfills for Node.js environment (MUST come first before any imports)
// Learn more: https://github.com/testing-library/jest-dom
import '@testing-library/jest-dom';
import { TextDecoder, TextEncoder } from 'util';
// Polyfill fetch for tests
import 'whatwg-fetch';

global.TextEncoder = TextEncoder;
global.TextDecoder = TextDecoder;

process.env.NEXT_PUBLIC_APP_URL = 'http://localhost:3000';

// Mock Next.js navigation
jest.mock('next/navigation', () => ({
  useRouter: jest.fn(() => ({
    push: jest.fn(),
    replace: jest.fn(),
    refresh: jest.fn(),
    back: jest.fn(),
  })),
  usePathname: jest.fn(() => '/'),
  useSearchParams: jest.fn(() => new URLSearchParams()),
  redirect: jest.fn(),
}));

// Mock global fetch
global.fetch = jest.fn();

// Suppress console output in tests (expected during error handling)
global.console.error = jest.fn();
global.console.log = jest.fn();
global.console.warn = jest.fn();

// Reset mocks before each test
beforeEach(() => {
  jest.clearAllMocks();
});
