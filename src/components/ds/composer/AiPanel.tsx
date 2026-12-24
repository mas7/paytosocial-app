'use client';

import { useEffect, useRef, useState } from 'react';

import styles from './composer.module.css';
import type { PlatformKey } from '@/components/sections/hero-plan/platforms';

import type { ComposerAi } from './types';

interface Props {
  ai: ComposerAi;
  /** Current editor text (the panel rewrites it in place). */
  text: string;
  limit: number;
  platformName: string;
  /** Selected networks, passed to the AI with the limit. */
  platforms: PlatformKey[];
  onApply: (text: string) => void;
  onClose: () => void;
}

const Spark = ({ size = 12 }: { size?: number }) => (
  <svg width={size} height={size} viewBox="0 0 16 16" fill="currentColor" aria-hidden="true">
    <path d="M8 1l1.8 4.7L14.5 7.5l-4.7 1.8L8 14l-1.8-4.7L1.5 7.5l4.7-1.8z" />
  </svg>
);

/** 360px assistant popover: action pills, thinking dots, result cards with Use, applied banner with Undo, free prompt. */
export default function AiPanel({ ai, text, limit, platformName, platforms, onApply, onClose }: Props) {
  const root = useRef<HTMLDivElement>(null);
  const seq = useRef(0);
  const [active, setActive] = useState<string | null>(null);
  const [thinking, setThinking] = useState<string | null>(null);
  const [results, setResults] = useState<{ title: string; text: string }[]>([]);
  const [prompt, setPrompt] = useState('');
  const [undo, setUndo] = useState<string | null>(null);

  useEffect(() => {
    const onDown = (e: MouseEvent) => {
      const t = e.target as Element;
      if (!root.current?.contains(t) && !t.closest('[data-ai-toggle]')) onClose();
    };
    document.addEventListener('mousedown', onDown);
    return () => document.removeEventListener('mousedown', onDown);
  }, [onClose]);

  const run = async (action: string) => {
    const id = ++seq.current;
    setActive(action);
    setThinking(`${action.replace(/\.*$/, '')}…`);
    setResults([]);
    setUndo(null);
    try {
      const out = await ai.run(action, text, { platforms, limit });
      if (id === seq.current) setResults(out);
    } catch {
      if (id === seq.current)
        setResults([
          { title: 'Something went wrong', text: 'The assistant did not answer. Try again.' },
        ]);
    } finally {
      if (id === seq.current) setThinking(null);
    }
  };

  const send = () => {
    const p = prompt.trim();
    if (!p) return;
    setPrompt('');
    void run(p);
  };

  return (
    <div ref={root} className={styles.ai} role="dialog" aria-label="AI assistant">
      <div className={styles.aiHead}>
        <span className={styles.aiSpark}>
          <Spark />
        </span>
        <span className={styles.aiTitle}>Assistant</span>
        <span className={styles.aiMeta}>
          {platformName} · {text.length}/{limit}
        </span>
        <button
          type="button"
          className={styles.aiClose}
          onClick={onClose}
          aria-label="Close assistant"
        >
          ×
        </button>
      </div>
      <div className={styles.aiActions}>
        {ai.actions.map((a) => (
          <button
            key={a}
            type="button"
            className={`${styles.aiPill} ${a === active ? styles.aiPillOn : ''}`}
            aria-pressed={a === active}
            onClick={() => void run(a)}
          >
            {a}
          </button>
        ))}
      </div>
      <div className={styles.aiBody}>
        {thinking && (
          <div className={styles.aiThinking} role="status">
            <span className={styles.aiDots}>
              <span />
              <span />
              <span />
            </span>
            {thinking}
          </div>
        )}
        {!thinking && !results.length && !undo && (
          <div className={styles.aiIdle}>
            Pick an action or describe what you want. I rewrite in place and keep Undo handy.
            Nothing is scheduled or charged from here.
          </div>
        )}
        {results.map((r, i) => (
          <div key={i} className={styles.aiResult}>
            <div className={styles.aiResultHead}>
              <b>{r.title}</b>
              <span
                className={`${styles.aiCount} ${r.text.length > limit ? styles.aiCountOver : ''}`}
              >
                {r.text.length}/{limit}
              </span>
              <button
                type="button"
                className={styles.aiUse}
                onClick={() => {
                  setUndo(text);
                  onApply(r.text);
                }}
              >
                Use
              </button>
            </div>
            <div className={styles.aiResultText}>{r.text}</div>
          </div>
        ))}
        {undo !== null && (
          <div className={styles.aiApplied} role="status">
            <svg
              width="12"
              height="12"
              viewBox="0 0 10 10"
              fill="none"
              stroke="currentColor"
              strokeWidth="1.8"
              aria-hidden="true"
            >
              <path d="M2 5l2.2 2.2L8 3" />
            </svg>
            Applied to the editor.
            <a
              role="button"
              tabIndex={0}
              onClick={() => {
                onApply(undo);
                setUndo(null);
              }}
              onKeyDown={(e) => e.key === 'Enter' && (onApply(undo), setUndo(null))}
            >
              Undo
            </a>
          </div>
        )}
      </div>
      <div className={styles.aiPrompt}>
        <input
          value={prompt}
          onChange={(e) => setPrompt(e.target.value)}
          onKeyDown={(e) => e.key === 'Enter' && send()}
          placeholder="e.g. make it sound less salesy"
          aria-label="Ask the assistant"
        />
        <button type="button" className={styles.aiSend} onClick={send} aria-label="Send">
          <svg
            width="14"
            height="14"
            viewBox="0 0 16 16"
            fill="none"
            stroke="currentColor"
            strokeWidth="1.8"
            aria-hidden="true"
          >
            <path d="M8 13V3M4 7l4-4 4 4" />
          </svg>
        </button>
      </div>
    </div>
  );
}
