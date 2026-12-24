'use client';

import { useState, type RefObject } from 'react';

import styles from './assistant.module.css';

export default function AssistantInput({
  onSend,
  disabled,
  inputRef,
}: {
  onSend: (text: string) => void;
  disabled: boolean;
  inputRef: RefObject<HTMLInputElement | null>;
}) {
  const [value, setValue] = useState('');
  const text = value.trim();
  return (
    <form
      className={styles.foot}
      onSubmit={(e) => {
        e.preventDefault();
        if (!text || disabled) return;
        onSend(text);
        setValue('');
      }}
    >
      <input
        ref={inputRef}
        className={styles.input}
        value={value}
        onChange={(e) => setValue(e.target.value)}
        placeholder="Ask anything, or describe a post…"
        aria-label="Message the assistant"
        autoComplete="off"
        maxLength={2000}
      />
      <button type="submit" className={styles.send} disabled={disabled || !text} aria-label="Send">
        <svg width="16" height="16" viewBox="0 0 16 16" fill="none" stroke="currentColor" strokeWidth="1.8" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
          <path d="M8 13V3M4 7l4-4 4 4" />
        </svg>
      </button>
    </form>
  );
}
