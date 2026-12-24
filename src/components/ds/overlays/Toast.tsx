'use client';

import { createContext, useCallback, useContext, useRef, useState, type ReactNode } from 'react';

import styles from './overlays.module.css';

export type ToastTone = 'success' | 'error' | 'action';

export interface ToastOptions {
  title: ReactNode;
  description?: ReactNode;
  /** success (green check) · error (red !) · action (dark bar with an Undo-style button) */
  tone?: ToastTone;
  action?: { label: string; onClick: () => void };
}

interface ToastItem extends ToastOptions {
  id: number;
}

const TONE_CLASS: Record<ToastTone, string> = {
  success: styles.toastSuccess,
  error: styles.toastError,
  action: styles.toastAction,
};

const ICON: Record<ToastTone, ReactNode> = {
  success: (
    <svg width="11" height="11" viewBox="0 0 10 10" fill="none" stroke="currentColor" strokeWidth="1.8" aria-hidden="true">
      <path d="M2 5l2.2 2.2L8 3" />
    </svg>
  ),
  error: '!',
  action: null,
};

/** One toast card (360 wide, radius 8, shadow md). Used by the provider; render directly for static previews. */
export function ToastCard({ tone = 'success', title, description, action, onClose }: ToastOptions & { onClose?: () => void }) {
  return (
    <div className={`${styles.toast} ${TONE_CLASS[tone]}`} role="status">
      {ICON[tone] && <span className={styles.toastIcon}>{ICON[tone]}</span>}
      <div className={styles.toastText}>
        <div className={styles.toastTitle}>{title}</div>
        {description && <div className={styles.toastDesc}>{description}</div>}
      </div>
      {action && (
        <button
          type="button"
          className={styles.toastActionBtn}
          onClick={() => {
            action.onClick();
            onClose?.();
          }}
        >
          {action.label}
        </button>
      )}
      {tone !== 'action' && onClose && (
        <button type="button" className={styles.toastClose} onClick={onClose} aria-label="Dismiss">
          ×
        </button>
      )}
    </div>
  );
}

/** In-context variant: dark pill anchored bottom-centre of a `position:relative` panel (calendar "moved · Undo"). */
export function ToastInline({ children, action }: { children: ReactNode; action?: { label: string; onClick: () => void } }) {
  return (
    <div className={styles.toastInline} role="status">
      {children}
      {action && (
        <button type="button" className={styles.toastActionBtn} onClick={action.onClick}>
          {action.label}
        </button>
      )}
    </div>
  );
}

const ToastContext = createContext<((opts: ToastOptions) => void) | null>(null);

const DURATION = 5000;
const MAX = 3;

/** Mount once near the root. Toasts render top-right, auto-dismiss after 5s, at most 3 stacked (oldest drops). */
export function ToastProvider({ children }: { children: ReactNode }) {
  const [items, setItems] = useState<ToastItem[]>([]);
  const seq = useRef(0);

  const dismiss = useCallback((id: number) => setItems((list) => list.filter((t) => t.id !== id)), []);

  const toast = useCallback(
    (opts: ToastOptions) => {
      const id = ++seq.current;
      setItems((list) => [...list, { ...opts, id }].slice(-MAX));
      window.setTimeout(() => dismiss(id), DURATION);
    },
    [dismiss],
  );

  return (
    <ToastContext.Provider value={toast}>
      {children}
      <div className={styles.toasts} aria-live="polite">
        {items.map(({ id, ...t }) => (
          <ToastCard key={id} {...t} onClose={() => dismiss(id)} />
        ))}
      </div>
    </ToastContext.Provider>
  );
}

/** `const toast = useToast(); toast({ title, tone: 'success' })` — requires a ToastProvider above. */
export function useToast() {
  const ctx = useContext(ToastContext);
  if (!ctx) throw new Error('useToast must be used inside <ToastProvider>');
  return ctx;
}
