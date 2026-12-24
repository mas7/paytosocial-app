'use client';

import { useEffect, useState } from 'react';

import { ASSISTANT_EVENT } from '@/app/dashboard/DashboardContext';

import AssistantPanel, { SparkleIcon } from './AssistantPanel';
import styles from './assistant.module.css';

/** Fixed 48px launcher (bottom-right). Opens on click, `A` / ⌘K (via `pts:assistant`) and ⌘J; hidden while the drawer is open. */
export default function AssistantButton() {
  const [open, setOpen] = useState(false);
  const [prompt, setPrompt] = useState<{ text: string; n: number } | null>(null);

  useEffect(() => {
    const onOpen = (e: Event) => {
      const text = (e as CustomEvent<{ prompt?: string }>).detail?.prompt;
      setOpen(true);
      if (text) setPrompt((p) => ({ text, n: (p?.n ?? 0) + 1 }));
    };
    const onKey = (e: KeyboardEvent) => {
      if ((e.metaKey || e.ctrlKey) && e.key.toLowerCase() === 'j') {
        e.preventDefault();
        setOpen((o) => !o);
      }
    };
    window.addEventListener(ASSISTANT_EVENT, onOpen);
    window.addEventListener('keydown', onKey);
    return () => {
      window.removeEventListener(ASSISTANT_EVENT, onOpen);
      window.removeEventListener('keydown', onKey);
    };
  }, []);

  return (
    <>
      {!open && (
        <button type="button" className={styles.launcher} onClick={() => setOpen(true)} title="Assistant (A)" aria-label="Open assistant">
          <SparkleIcon size={20} />
        </button>
      )}
      <AssistantPanel open={open} onClose={() => setOpen(false)} prompt={prompt} />
    </>
  );
}
