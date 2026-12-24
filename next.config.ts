import type { NextConfig } from 'next';
import { withAxiom } from 'next-axiom';

import withBundleAnalyzer from '@next/bundle-analyzer';

const bundleAnalyzer = withBundleAnalyzer({
  enabled: process.env.ANALYZE === 'true',
});

// The Laravel API origin the browser may call and load uploaded media from.
const apiOrigin = new URL(process.env.NEXT_PUBLIC_API_URL ?? 'http://localhost:8000').origin;

const nextConfig: NextConfig = {
  // Produce a self-contained output directory for Docker/standalone deployments.
  // Gated behind DOCKER_BUILD because Turbopack (the default `next build`) does not
  // emit the *.nft.json trace files that `output: 'standalone'` requires, which breaks
  // the normal Hostinger build. The Dockerfile sets DOCKER_BUILD=true and builds
  // with `next build --webpack`, so standalone output is produced only there.
  output: process.env.DOCKER_BUILD === 'true' ? 'standalone' : undefined,

  // Generate stable build ID in development, unique in production
  generateBuildId: async () => {
    if (process.env.NODE_ENV === 'development') {
      // Stable ID in development to prevent server action errors
      return 'development';
    }
    // Use timestamp + random string for unique production builds
    return `build-${Date.now()}-${Math.random().toString(36).substring(7)}`;
  },

  // Performance optimizations
  compiler: {
    // Remove console logs in production for smaller bundle
    removeConsole:
      process.env.NODE_ENV === 'production'
        ? {
            exclude: ['error', 'warn'],
          }
        : false,
  },

  // Production source maps (disable for smaller build)
  productionBrowserSourceMaps: false,

  // Image optimization (AVIF/WebP for smaller file sizes)
  images: {
    formats: ['image/avif', 'image/webp'],
    minimumCacheTTL: 60,
    deviceSizes: [640, 750, 828, 1080, 1200, 1920, 2048, 3840],
    imageSizes: [16, 32, 48, 64, 96, 128, 256, 384],
    remotePatterns: [
      // Instagram CDN
      {
        protocol: 'https',
        hostname: '*.cdninstagram.com',
      },
      // Facebook CDN
      {
        protocol: 'https',
        hostname: '*.fbcdn.net',
      },
      // Twitter/X CDN
      {
        protocol: 'https',
        hostname: '*.twimg.com',
      },
      // LinkedIn CDN
      {
        protocol: 'https',
        hostname: '*.licdn.com',
      },
      // YouTube CDN
      {
        protocol: 'https',
        hostname: '*.ytimg.com',
      },
      {
        protocol: 'https',
        hostname: '*.ggpht.com',
      },
      // Pinterest CDN
      {
        protocol: 'https',
        hostname: '*.pinimg.com',
      },
      // TikTok CDN
      {
        protocol: 'https',
        hostname: '*.tiktokcdn.com',
      },
      {
        protocol: 'https',
        hostname: '*.tiktok.com',
      },
      // Snapchat CDN
      {
        protocol: 'https',
        hostname: '*.snapchat.com',
      },
      {
        protocol: 'https',
        hostname: '*.sc-cdn.net',
      },
      // Threads (uses Instagram CDN but adding explicitly)
      {
        protocol: 'https',
        hostname: 'scontent.cdninstagram.com',
      },
      // Example.com for testing (development only)
      {
        protocol: 'https',
        hostname: 'example.com',
      },
    ],
  },

  // Cache headers and security headers configuration
  async headers() {
    // Security headers applied to all routes
    const securityHeaders = [
      {
        key: 'X-DNS-Prefetch-Control',
        value: 'on',
      },
      {
        key: 'Strict-Transport-Security',
        value: 'max-age=31536000; includeSubDomains',
      },
      {
        key: 'X-Frame-Options',
        value: 'SAMEORIGIN',
      },
      {
        key: 'X-Content-Type-Options',
        value: 'nosniff',
      },
      {
        key: 'X-XSS-Protection',
        value: '1; mode=block',
      },
      {
        key: 'Referrer-Policy',
        value: 'strict-origin-when-cross-origin',
      },
      {
        key: 'Permissions-Policy',
        value: 'camera=(), microphone=(), geolocation=()',
      },
      {
        // Content Security Policy
        key: 'Content-Security-Policy',
        value: [
          "default-src 'self'",
          "script-src 'self' 'unsafe-eval' 'unsafe-inline'",
          "style-src 'self' 'unsafe-inline' https://api.fontshare.com https://cdn.jsdelivr.net",
          `img-src 'self' data: blob: https: ${apiOrigin}`,
          `media-src 'self' data: blob: https: ${apiOrigin}`,
          "font-src 'self' data: https://cdn.fontshare.com https://cdn.jsdelivr.net",
          // The browser calls the Laravel API directly (Sanctum cookies + CORS).
          `connect-src 'self' ${apiOrigin} https://api.axiom.co`,
          "frame-src 'self'",
          "worker-src 'self' blob:",
          "object-src 'none'",
          "base-uri 'self'",
          "form-action 'self'",
          "frame-ancestors 'none'",
          // Upgrading would rewrite a plain-http local API URL to https and break development.
          ...(apiOrigin.startsWith('https:') ? ['upgrade-insecure-requests'] : []),
        ].join('; '),
      },
    ];

    return [
      {
        // Apply security headers to all routes
        source: '/:path*',
        headers: securityHeaders,
      },
      {
        // Cache static assets for 1 year
        source: '/static/:path*',
        headers: [
          ...securityHeaders,
          {
            key: 'Cache-Control',
            value:
              process.env.NODE_ENV === 'production'
                ? 'public, max-age=31536000, immutable'
                : 'no-store',
          },
        ],
      },
      {
        // Cache Next.js build assets for 1 year
        source: '/_next/static/:path*',
        headers: [
          ...securityHeaders,
          {
            key: 'Cache-Control',
            value:
              process.env.NODE_ENV === 'production'
                ? 'public, max-age=31536000, immutable'
                : 'no-store',
          },
        ],
      },
      {
        // Cache images for 1 week
        source: '/:path*.{jpg,jpeg,png,gif,webp,svg,ico}',
        headers: [
          ...securityHeaders,
          {
            key: 'Cache-Control',
            value:
              process.env.NODE_ENV === 'production'
                ? 'public, max-age=604800, stale-while-revalidate=86400'
                : 'no-store',
          },
        ],
      },
      {
        // Don't cache HTML pages (always fresh)
        source: '/:path*.html',
        headers: [
          ...securityHeaders,
          {
            key: 'Cache-Control',
            value: 'public, max-age=0, must-revalidate',
          },
        ],
      },
      {
        // Don't cache API routes
        source: '/api/:path*',
        headers: [
          ...securityHeaders,
          {
            key: 'Cache-Control',
            value: 'no-store, max-age=0',
          },
        ],
      },
    ];
  },

  // Turbopack configuration (empty to silence warning)
  turbopack: {},

  // Experimental optimizations
  experimental: {
    // Optimize package imports to reduce bundle size
    optimizePackageImports: ['framer-motion', 'lucide-react'],

    // Reduce memory usage in development
    webpackMemoryOptimizations: true,

    // Note: cacheComponents (PPR) disabled due to incompatibility with revalidate
    // Using Suspense boundaries + React cache() + parallel queries instead
    // These provide similar performance benefits without breaking changes
  },

  // Webpack configuration for memory optimization
  webpack: (config, { dev }) => {
    if (dev) {
      // Reduce memory usage in development
      config.watchOptions = {
        ...config.watchOptions,
        ignored: ['**/node_modules/**', '**/.git/**', '**/.next/**', '**/dist/**', '**/build/**'],
      };
    }
    return config;
  },
};

export default withAxiom(bundleAnalyzer(nextConfig));
