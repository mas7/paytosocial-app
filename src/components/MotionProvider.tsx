'use client';

import { ReactNode } from 'react';

import { LazyMotion } from 'framer-motion';

// Dynamically import motion features to reduce initial bundle size
// This reduces Framer Motion from ~34kb to ~4.6kb on initial load
const loadFeatures = () => import('@/lib/motion-features').then((res) => res.default);

export function MotionProvider({ children }: { children: ReactNode }) {
  return (
    <LazyMotion features={loadFeatures} strict>
      {children}
    </LazyMotion>
  );
}
