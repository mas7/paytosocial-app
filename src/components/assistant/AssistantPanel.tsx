'use client';

import { useCallback, useEffect, useRef, useState } from 'react';

import { useDashboard } from '@/app/dashboard/DashboardContext';
import { Button } from '@/components/ds';
import ov from '@/components/ds/overlays/overlays.module.css';

import AssistantInput from './AssistantInput';
import AssistantMessage, { type ChatMessage } from './AssistantMessage';
import ConversationHistory from './ConversationHistory';
import ProposalCard from './ProposalCard';
import QuickActions from './QuickActions';
import { type Proposal, assistantApi, assistantError } from './api';
import styles from './assistant.module.css';

export const SparkleIcon = ({ size = 14 }: { size?: number }) => (
  <svg width={size} height={size} viewBox="0 0 16 16" fill="currentColor" aria-hidden="true">
    <path d="M8 1l1.8 4.7L14.5 7.5l-4.7 1.8L8 14l-1.8-4.7L1.5 7.5l4.7-1.8z" />
  </svg>
);

const Icon = {
  close: <path d="M4 4l8 8M12 4l-8 8" />,
  plus: <path d="M8 3v10M3 8h10" />,
  history: <path d="M8 4.5V8l2.5 1.5M14 8A6 6 0 1 1 3.6 4M3 2v3h3" />,
  back: <path d="M10 3L5 8l5 5" />,
};

function IconButton({ icon, label, onClick }: { icon: keyof typeof Icon; label: string; onClick: () => void }) {
  return (
    <button type="button" className={styles.iconBtn} onClick={onClick} aria-label={label} title={label}>
      <svg width="14" height="14" viewBox="0 0 16 16" fill="none" stroke="currentColor" strokeWidth="1.8" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
        {Icon[icon]}
      </svg>
    </button>
  );
}

let seq = 0;
const nextId = () => `m${Date.now()}-${++seq}`;

/**
 * 420px right drawer on a native `<dialog>` (same scrim + slide as the DS Drawer; own header/body/footer
 * because the chat needs a pinned header and input with a scrolling thread between them).
 */
export default function AssistantPanel({ open, onClose, prompt }: { open: boolean; onClose: () => void; prompt: { text: string; n: number } | null }) {
  const d = useDashboard();
  const api = assistantApi(d.workspace?.id ?? '');
  const dialogRef = useRef<HTMLDialogElement>(null);
  const inputRef = useRef<HTMLInputElement>(null);
  const endRef = useRef<HTMLDivElement>(null);
  const [messages, setMessages] = useState<(ChatMessage & { proposals?: Proposal[] })[]>([]);
  const [conversationId, setConversationId] = useState<string | null>(null);
  const [loading, setLoading] = useState(false);
  const [history, setHistory] = useState(false);

  useEffect(() => {
    const el = dialogRef.current;
    if (!el) return;
    if (open && !el.open) el.showModal();
    if (!open && el.open) el.close();
    if (!open) return;
    const prev = document.body.style.overflow;
    document.body.style.overflow = 'hidden';
    inputRef.current?.focus();
    return () => {
      document.body.style.overflow = prev;
    };
  }, [open]);

  useEffect(() => {
    endRef.current?.scrollIntoView({ block: 'end' });
  }, [messages, loading]);

  const send = useCallback(
    async (text: string) => {
      setMessages((prev) => [...prev, { id: nextId(), role: 'user', content: text }]);
      setHistory(false);
      setLoading(true);
      try {
        const res = await api.send(text, conversationId);
        setConversationId(res.conversation_id);
        setMessages((prev) => [...prev, { id: res.message.id, role: 'assistant', content: res.message.content, proposals: res.proposals }]);
      } catch (e) {
        const why = assistantError(e, 'Check your connection and try again.');
        setMessages((prev) => [...prev, { id: nextId(), role: 'assistant', error: true, content: `**Couldn't reach the assistant.** ${why}` }]);
      } finally {
        setLoading(false);
      }
    },
    // `api` is rebuilt each render from the workspace id, which is what matters here.
    // eslint-disable-next-line react-hooks/exhaustive-deps
    [conversationId, d.workspace?.id]
  );

  // openAssistant(prompt) / pts:assistant with a prompt: send it as soon as the drawer opens.
  const sendRef = useRef(send);
  sendRef.current = send;
  useEffect(() => {
    if (prompt?.text) void sendRef.current(prompt.text);
  }, [prompt]);

  /** A stored conversation; its drafts are shown after the last answer (the API does not link them to messages). */
  const loadConversation = async (id: string) => {
    setHistory(false);
    try {
      const conversation = await api.conversation(id);
      const rows = conversation.messages.map((m) => ({ id: m.id, role: m.role, content: m.content }) as ChatMessage & { proposals?: Proposal[] });
      const last = rows.findLastIndex((m) => m.role === 'assistant');
      if (last >= 0) rows[last] = { ...rows[last], proposals: conversation.proposals };
      setConversationId(id);
      setMessages(rows);
    } catch (e) {
      setMessages([{ id: nextId(), role: 'assistant', error: true, content: `**Couldn't open that conversation.** ${assistantError(e, 'Try again.')}` }]);
    }
  };

  /** Deletes the stored conversation, not just what is on screen. */
  const clear = async () => {
    if (conversationId) await api.clear(conversationId).catch(() => undefined);
    newChat();
  };

  const newChat = () => {
    setMessages([]);
    setConversationId(null);
    setHistory(false);
    inputRef.current?.focus();
  };

  const first = d.user.name.includes('@') ? '' : d.user.name.split(' ')[0];
  const sub = [d.workspace?.name, d.isOwner && (d.trial.active ? `${d.trial.daysLeft} trial days left` : 'trial ended')].filter(Boolean).join(' · ');

  return (
    <dialog
      ref={dialogRef}
      className={`${ov.dialog} ${ov.drawer}`}
      style={{ width: 420 }}
      aria-label="Assistant"
      onCancel={(e) => {
        e.preventDefault();
        onClose();
      }}
      onClick={(e) => {
        if (e.target === dialogRef.current) onClose();
      }}
    >
      <div className={styles.panel}>
        <div className={styles.head}>
          {history ? <IconButton icon="back" label="Back to chat" onClick={() => setHistory(false)} /> : <span className={styles.tile}><SparkleIcon /></span>}
          <div className={styles.headText}>
            <h2 className={styles.title}>{history ? 'Conversations' : 'Assistant'}</h2>
            <div className={styles.sub}>{sub}</div>
          </div>
          <div className={styles.headActions}>
            {!history && messages.length > 0 && (
              <Button variant="ghost" size="sm" onClick={() => void clear()}>
                Clear
              </Button>
            )}
            {!history && <IconButton icon="plus" label="New chat" onClick={newChat} />}
            {!history && <IconButton icon="history" label="Conversations" onClick={() => setHistory(true)} />}
            <IconButton icon="close" label="Close" onClick={onClose} />
          </div>
        </div>

        <div className={styles.body}>
          {history ? (
            <ConversationHistory currentId={conversationId} onSelect={loadConversation} load={api.conversations} />
          ) : (
            <>
              {messages.length === 0 && (
                <div className={`${styles.bubble} ${styles.assistant}`}>
                  <p>
                    Hi{first ? ` ${first}` : ''}. I can draft and schedule posts from a sentence, tell you what&apos;s queued, and answer how-to
                    questions. I always show the post and wait for your yes before creating it.
                  </p>
                </div>
              )}
              {messages.map((m) => (
                <div key={m.id} className={styles.turn}>
                  <AssistantMessage message={m} />
                  {m.proposals?.map((p) => <ProposalCard key={p.id} proposal={p} />)}
                </div>
              ))}
              {loading && (
                <div className={`${styles.bubble} ${styles.assistant} ${styles.typing}`} aria-label="Assistant is typing">
                  <span />
                  <span />
                  <span />
                </div>
              )}
              {messages.length === 0 && !loading && <QuickActions onPick={send} readOnly={d.isViewer} />}
              <div ref={endRef} />
            </>
          )}
        </div>

        {!history && <AssistantInput onSend={send} disabled={loading} inputRef={inputRef} />}
      </div>
    </dialog>
  );
}
