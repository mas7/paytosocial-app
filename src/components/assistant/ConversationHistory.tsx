'use client';

import { useEffect, useState } from 'react';

import { EmptyState, Skeleton } from '@/components/ds';

import type { ConversationSummary } from './api';
import styles from './assistant.module.css';

function when(iso: string | null) {
  if (!iso) return '';
  const d = new Date(iso);
  const day = d.toDateString() === new Date().toDateString() ? 'Today' : d.toLocaleDateString('en-US', { month: 'short', day: 'numeric' });
  return `${day} · ${d.toLocaleTimeString('en-US', { hour: '2-digit', minute: '2-digit', hour12: false })}`;
}

/** "Conversations" list inside the drawer body: title + mono date rows. */
export default function ConversationHistory({
  currentId,
  onSelect,
  load,
}: {
  currentId: string | null;
  onSelect: (id: string) => void;
  load: () => Promise<ConversationSummary[]>;
}) {
  const [items, setItems] = useState<ConversationSummary[] | null>(null);

  // Loads once per opening of the list; `load` is a fresh function every render.
  useEffect(() => {
    let live = true;
    load().then(
      (c) => live && setItems(c),
      () => live && setItems([])
    );
    return () => {
      live = false;
    };
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, []);

  return (
    <>
      <div className={styles.listHead}>Conversations</div>
      {items === null ? (
        [0, 1, 2].map((i) => <Skeleton key={i} height={38} radius={6} />)
      ) : items.length === 0 ? (
        <EmptyState bare title="No conversations yet" description="Your threads with the assistant show up here." />
      ) : (
        items.map((c) => (
          <button
            key={c.id}
            type="button"
            className={`${styles.row} ${c.id === currentId ? styles.rowActive : ''}`}
            onClick={() => onSelect(c.id)}
          >
            <span className={styles.rowTitle}>{c.title || 'New conversation'}</span>
            <span className={styles.rowWhen}>{when(c.last_message_at)}</span>
          </button>
        ))
      )}
    </>
  );
}
