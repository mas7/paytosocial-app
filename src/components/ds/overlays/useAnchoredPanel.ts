import { useLayoutEffect, useRef, type RefObject } from 'react';

/** Minimum distance kept between a panel and the viewport edges. */
const EDGE = 8;

/** Where a panel opened from `el` is portaled: the open `<dialog>` it sits in (the rest of the page is inert), else `<body>`. */
export const portalHost = (el: Element | null): HTMLElement => el?.closest('dialog') ?? document.body;

/**
 * Fixed-positions an open, portaled panel against its anchor, so `overflow: hidden` ancestors can't clip
 * it: `gap` px below the anchor (above when there is no room below), aligned to its left or right edge,
 * kept inside the viewport, and following the anchor on scroll and resize. Styles are written directly,
 * so scrolling doesn't re-render the owner. Returns the ref to put on the panel.
 */
export default function useAnchoredPanel<T extends HTMLElement>(
  open: boolean,
  anchor: RefObject<HTMLElement | null>,
  { align = 'left', gap = 4, matchWidth = false }: { align?: 'left' | 'right'; gap?: number; matchWidth?: boolean } = {},
) {
  const panel = useRef<T>(null);

  useLayoutEffect(() => {
    if (!open) return;
    const place = () => {
      const el = panel.current;
      const a = anchor.current?.getBoundingClientRect();
      if (!el || !a) return;
      if (matchWidth) el.style.minWidth = `${a.width}px`;
      const m = el.getBoundingClientRect();
      const below = a.bottom + gap;
      const above = a.top - gap - m.height;
      const top = below + m.height > window.innerHeight - EDGE && above >= EDGE ? above : below;
      const wanted = align === 'left' ? a.left : a.right - m.width;
      const left = Math.max(EDGE, Math.min(wanted, window.innerWidth - m.width - EDGE));
      Object.assign(el.style, { position: 'fixed', top: `${top}px`, left: `${left}px`, right: 'auto' });
    };
    place();
    window.addEventListener('scroll', place, true);
    window.addEventListener('resize', place);
    return () => {
      window.removeEventListener('scroll', place, true);
      window.removeEventListener('resize', place);
    };
  }, [open, anchor, align, gap, matchWidth]);

  return panel;
}
