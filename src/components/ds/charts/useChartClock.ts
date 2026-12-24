'use client';

import { useCallback, useEffect, useRef, useState } from 'react';

/** Lightly damped spring: overshoots ~4% then settles at 1. */
export function spring(t: number) {
  t = Math.max(0, Math.min(1, t));
  return 1 - Math.exp(-6 * t) * Math.cos(9 * t) * (1 - t);
}

/** Cubic ease-out. */
export function ease(t: number) {
  t = Math.max(0, Math.min(1, t));
  return 1 - Math.pow(1 - t, 3);
}

/**
 * One clock for every chart on a page: `progress` runs 0→1 over `duration` ms on mount,
 * `replay()` restarts it (call it on period change too).
 */
export function useChartClock(duration = 1600) {
  const [progress, setProgress] = useState(0);
  const raf = useRef(0);

  const run = useCallback(() => {
    cancelAnimationFrame(raf.current);
    const t0 = performance.now();
    const tick = () => {
      const t = Math.min(1, (performance.now() - t0) / duration);
      setProgress(t);
      if (t < 1) raf.current = requestAnimationFrame(tick);
    };
    raf.current = requestAnimationFrame(tick);
  }, [duration]);

  const replay = useCallback(() => {
    setProgress(0);
    run();
  }, [run]);

  useEffect(() => {
    run();
    return () => cancelAnimationFrame(raf.current);
  }, [run]);

  return { progress, replay };
}
