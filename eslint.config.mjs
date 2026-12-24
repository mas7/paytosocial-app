import nextVitals from 'eslint-config-next/core-web-vitals';
import nextTs from 'eslint-config-next/typescript';
import { defineConfig, globalIgnores } from 'eslint/config';

const eslintConfig = defineConfig([
  ...nextVitals,
  ...nextTs,
  // Override default ignores of eslint-config-next.
  globalIgnores([
    // Default ignores of eslint-config-next:
    '.next/**',
    'landing/.next/**', // Build output directory
    'out/**',
    'build/**',
    'next-env.d.ts',
    // Additional ignores:
    'scripts/**', // Utility scripts, not production code
    'jest.config.js', // Jest config file
    'jest.setup.js', // Jest setup file
    'node_modules/**',
    'coverage/**',
    '.worktrees/**', // linked git worktrees
    'dist/**',
    'backend/**', // Laravel API: linted by Pint/PHPStan; vendor/ ships third-party JS
  ]),
  {
    rules: {
      // Allow `any` in catch blocks and error handling
      // TODO: Gradually migrate to `unknown` type
      '@typescript-eslint/no-explicit-any': 'warn',
      // Allow unused vars with underscore prefix
      '@typescript-eslint/no-unused-vars': [
        'warn', // Downgraded to warning
        {
          argsIgnorePattern: '^_',
          varsIgnorePattern: '^_',
          caughtErrorsIgnorePattern: '^_',
        },
      ],
      // Relax unescaped entities rule for marketing content
      'react/no-unescaped-entities': 'warn',
      // Allow impure functions in render for document numbers
      'react-hooks/purity': 'warn',
      // Warn about HTML links instead of erroring
      '@next/next/no-html-link-for-pages': 'warn',
      // Allow setState in effects for mounting patterns
      'react-hooks/set-state-in-effect': 'warn',
    },
  },
]);

export default eslintConfig;
