import type { Metadata } from 'next';

import { MotionProvider } from '@/components/MotionProvider';

import './globals.css';

export const metadata: Metadata = {
  title: 'PayToSocial - One Plan. Everything Unlimited.',
  description:
    'Social media scheduling for $49/month with everything unlimited: workspaces, accounts, posts, and team members. 30-day free trial, no card required. Schedule to X, LinkedIn, Facebook, Instagram, Threads, YouTube, Pinterest, TikTok, and Snapchat.',
  keywords: [
    'social media scheduling',
    'unlimited social media scheduler',
    'social media management',
    'Instagram scheduler',
    'Facebook scheduler',
    'Twitter scheduler',
    'LinkedIn scheduler',
  ],
  authors: [{ name: 'PayToSocial' }],
  openGraph: {
    title: 'PayToSocial - One Plan. Everything Unlimited.',
    description:
      '$49/month, everything unlimited. Start with a 30-day free trial, no card required.',
    type: 'website',
    url: 'https://paytosocial.com',
  },
  twitter: {
    card: 'summary_large_image',
    title: 'PayToSocial - One Plan. Everything Unlimited.',
    description:
      'Social media scheduling for $49/month, everything unlimited. 30-day free trial, no card required.',
  },
};

export default function RootLayout({
  children,
}: Readonly<{
  children: React.ReactNode;
}>) {
  return (
    <html lang="en" className="light">
      <head>
        <meta name="color-scheme" content="light" />
        {/* Design-system fonts: General Sans (Fontshare) + Commit Mono (jsDelivr) */}
        <link href="https://api.fontshare.com/v2/css?f[]=general-sans@400,500,600,700&display=swap" rel="stylesheet" />
        <link href="https://cdn.jsdelivr.net/npm/@fontsource/commit-mono@5/index.css" rel="stylesheet" />
        <link rel="dns-prefetch" href="https://stripe.com" />
      </head>
      <body
        className="antialiased"
      >

        <MotionProvider>{children}</MotionProvider>
      </body>
    </html>
  );
}
