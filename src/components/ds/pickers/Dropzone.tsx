'use client';

import { type DragEvent, useRef, useState } from 'react';

import styles from './pickers.module.css';

export type DropzoneState = 'idle' | 'dragging' | 'error';

const COPY: Record<DropzoneState, { title: string; hint: string }> = {
  idle: {
    title: 'Drop files here or click to browse',
    hint: 'PNG, JPG, GIF, MP4, MOV · up to 100 MB',
  },
  dragging: { title: 'Release to upload', hint: 'We will check platform limits as they land' },
  error: { title: 'Upload failed', hint: 'That file type is not supported' },
};

interface Props {
  /** Controlled state; when omitted, drag-over is tracked internally. */
  state?: DropzoneState;
  onFiles?: (files: File[]) => void;
  /** Called instead of opening the file browser (showcase cycling). */
  onClick?: () => void;
  title?: string;
  hint?: string;
  accept?: string;
  multiple?: boolean;
}

/** Dashed drop area: idle → dragging (brand) → error (danger). Click opens the file browser. */
export default function Dropzone({
  state,
  onFiles,
  onClick,
  title,
  hint,
  accept,
  multiple = true,
}: Props) {
  const [drag, setDrag] = useState(false);
  const input = useRef<HTMLInputElement>(null);
  const st: DropzoneState = state ?? (drag ? 'dragging' : 'idle');
  const copy = COPY[st];

  const onDrop = (e: DragEvent) => {
    e.preventDefault();
    setDrag(false);
    onFiles?.(Array.from(e.dataTransfer.files));
  };

  return (
    <div
      role="button"
      tabIndex={0}
      aria-label={title ?? copy.title}
      className={[
        styles.dz,
        st === 'dragging' ? styles.dzDragging : '',
        st === 'error' ? styles.dzError : '',
      ]
        .filter(Boolean)
        .join(' ')}
      onClick={() => (onClick ? onClick() : input.current?.click())}
      onKeyDown={(e) => {
        if (e.key === 'Enter' || e.key === ' ') {
          e.preventDefault();
          if (onClick) onClick();
          else input.current?.click();
        }
      }}
      onDragOver={(e) => {
        e.preventDefault();
        setDrag(true);
      }}
      onDragLeave={() => setDrag(false)}
      onDrop={onDrop}
    >
      <span className={styles.dzIcon} aria-hidden="true">
        <svg
          width="18"
          height="18"
          viewBox="0 0 16 16"
          fill="none"
          stroke="currentColor"
          strokeWidth="1.6"
        >
          {st === 'error' ? (
            <path d="M8 4v5M8 11.5v.5M2.5 13.5h11L8 2.5z" />
          ) : (
            <path d="M8 11V3M4.5 6.5L8 3l3.5 3.5M3 11v2h10v-2" />
          )}
        </svg>
      </span>
      <div className={styles.dzTitle}>{title ?? copy.title}</div>
      <div className={styles.dzHint}>{hint ?? copy.hint}</div>
      <input
        ref={input}
        type="file"
        className={styles.dzInput}
        accept={accept}
        multiple={multiple}
        tabIndex={-1}
        onChange={(e) => {
          onFiles?.(Array.from(e.target.files ?? []));
          e.target.value = '';
        }}
      />
    </div>
  );
}
