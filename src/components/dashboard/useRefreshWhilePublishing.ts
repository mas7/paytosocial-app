'use client';

import { useEffect } from 'react';

import { useRouter } from 'next/navigation';

import type { PostRowDto } from '@/lib/post-row';

const EVERY_MS = 5000;

/** True while any channel of these posts is still being sent or processed by its platform. */
export const inFlight = (posts: PostRowDto[]) =>
  posts.some((p) => p.status === 'publishing' || p.targets.some((t) => t.status === 'publishing' || t.status === 'processing'));

/**
 * Publishing finishes in the background (TikTok and YouTube process videos for minutes), so a page
 * showing posts in flight re-reads them every few seconds and stops once they settle.
 */
export function useRefreshWhilePublishing(active: boolean) {
  const router = useRouter();
  useEffect(() => {
    if (!active) return;
    const timer = window.setInterval(() => router.refresh(), EVERY_MS);
    return () => window.clearInterval(timer);
  }, [active, router]);
}
