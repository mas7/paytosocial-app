'use client';

import { cloneElement, useEffect, useRef, useState, type KeyboardEvent, type MouseEvent, type ReactElement, type ReactNode, type Ref } from 'react';
import { createPortal } from 'react-dom';

import styles from './overlays.module.css';
import useAnchoredPanel, { portalHost } from './useAnchoredPanel';

export type MenuItem =
  | 'separator'
  | {
      label: string;
      icon?: ReactNode;
      /** Mono hint on the right, e.g. "R". */
      shortcut?: string;
      /** Red text, danger-soft hover. Put it last. */
      destructive?: boolean;
      onSelect: () => void;
    };

/** Static 220px menu panel. Render inside `Menu` (positioned) or on its own for previews. */
export function MenuList({ items, onSelect, className, ref }: { items: MenuItem[]; onSelect?: () => void; className?: string; ref?: Ref<HTMLDivElement> }) {
  const onKeyDown = (e: KeyboardEvent<HTMLDivElement>) => {
    if (e.key !== 'ArrowDown' && e.key !== 'ArrowUp') return;
    e.preventDefault();
    const els = Array.from(e.currentTarget.querySelectorAll<HTMLButtonElement>('[role=menuitem]'));
    const i = els.indexOf(document.activeElement as HTMLButtonElement);
    const next = e.key === 'ArrowDown' ? (i + 1) % els.length : (i - 1 + els.length) % els.length;
    els[next]?.focus();
  };
  return (
    <div ref={ref} role="menu" className={`${styles.menu} ${className ?? ''}`} onKeyDown={onKeyDown}>
      {items.map((it, i) =>
        it === 'separator' ? (
          <div key={i} className={styles.menuSep} role="separator" />
        ) : (
          <button
            key={i}
            type="button"
            role="menuitem"
            className={`${styles.menuItem} ${it.destructive ? styles.menuDestructive : ''}`}
            onClick={() => {
              it.onSelect();
              onSelect?.();
            }}
          >
            <span className={styles.menuLabel}>
              {it.icon}
              {it.label}
            </span>
            {it.shortcut && <span className={styles.menuShortcut}>{it.shortcut}</span>}
          </button>
        ),
      )}
    </div>
  );
}

/**
 * Dropdown menu: click the trigger to open (`slideDown`), closes on outside click / Esc / Tab / select.
 * Keyboard: ↑↓ move, ↵ selects. Aligns to the trigger's right edge by default.
 *
 * The panel is portaled (to the open `<dialog>` it sits in, else `<body>`) and fixed-positioned
 * against the trigger, so `overflow: hidden` cards don't clip it. It opens upward when there is no
 * room below, stays inside the viewport, and follows the trigger on scroll and resize.
 */
export default function Menu({
  trigger,
  items,
  align = 'right',
}: {
  /** The button that opens the menu; receives onClick, aria-haspopup and aria-expanded. */
  trigger: ReactElement<{ onClick?: (e: MouseEvent<HTMLElement>) => void; 'aria-haspopup'?: string; 'aria-expanded'?: boolean }>;
  items: MenuItem[];
  align?: 'left' | 'right';
}) {
  /** Where the open panel is portaled to; null while closed. */
  const [host, setHost] = useState<HTMLElement | null>(null);
  const open = host !== null;
  const wrap = useRef<HTMLDivElement>(null);
  const focusTrigger = () => (wrap.current?.firstElementChild as HTMLElement | null)?.focus();
  const panel = useAnchoredPanel<HTMLDivElement>(open, wrap, { align });

  useEffect(() => {
    if (!open) return;
    panel.current?.querySelector<HTMLButtonElement>('[role=menuitem]')?.focus();
    const onDown = (e: PointerEvent) => {
      const t = e.target as Node;
      if (!wrap.current?.contains(t) && !panel.current?.contains(t)) setHost(null);
    };
    const onKey = (e: globalThis.KeyboardEvent) => {
      if (e.key === 'Escape') {
        setHost(null);
        focusTrigger();
      } else if (e.key === 'Tab' && panel.current?.contains(document.activeElement)) {
        // The panel lives at the end of its host, so hand focus back to the trigger and let Tab move on from there.
        setHost(null);
        focusTrigger();
      }
    };
    document.addEventListener('pointerdown', onDown);
    document.addEventListener('keydown', onKey);
    return () => {
      document.removeEventListener('pointerdown', onDown);
      document.removeEventListener('keydown', onKey);
    };
  }, [open, panel]);

  const toggle = (e: MouseEvent<HTMLElement>) => {
    const target = portalHost(e.currentTarget);
    setHost((h) => (h ? null : target));
  };

  return (
    <div ref={wrap} className={styles.menuWrap}>
      {cloneElement(trigger, { onClick: toggle, 'aria-haspopup': 'menu', 'aria-expanded': open })}
      {host && createPortal(<MenuList ref={panel} items={items} onSelect={() => setHost(null)} />, host)}
    </div>
  );
}
