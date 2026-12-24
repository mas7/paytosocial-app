'use client';

import { useState } from 'react';

import { Button, Card, Dropdown, Field, InlineAlert, Input, Textarea } from '@/components/ds';
import { apiBrowser } from '@/lib/api/browser';
import { ApiError } from '@/lib/api/errors';

import styles from './contact.module.css';

const TOPICS = [
  { value: 'general', label: 'General inquiry' },
  { value: 'support', label: 'Technical support', sub: 'Something broke or a post failed' },
  { value: 'billing', label: 'Billing question', sub: 'Charges, receipts, refunds' },
  { value: 'feature', label: 'Feature request' },
  { value: 'partnership', label: 'Partnership' },
  { value: 'other', label: 'Other' },
];

type Status = 'idle' | 'sending' | 'sent' | 'error';

export default function ContactForm() {
  const [name, setName] = useState('');
  const [email, setEmail] = useState('');
  const [topic, setTopic] = useState('');
  const [message, setMessage] = useState('');
  const [status, setStatus] = useState<Status>('idle');
  const [error, setError] = useState<string | null>(null);

  const onSubmit = async (e: React.FormEvent) => {
    e.preventDefault();
    if (status === 'sending') return;
    if (!topic) {
      setError('Pick a topic so it reaches the right person.');
      return;
    }
    setError(null);
    setStatus('sending');
    try {
      await apiBrowser.post('/api/v1/contact', { name, email, topic, message });
      setStatus('sent');
    } catch (e) {
      const reason = e instanceof ApiError && e.status !== 0 ? (e.firstFieldError() ?? e.message) : null;
      setError(reason ?? "We couldn't send that. Email support@paytosocial.com directly.");
      setStatus('error');
    }
  };

  if (status === 'sent') {
    return (
      <Card className={styles.formCard}>
        <InlineAlert tone="success">
          <b>Message sent.</b> We reply within 24 hours on business days, to {email}.
        </InlineAlert>
        <div>
          <Button
            variant="secondary"
            onClick={() => {
              setStatus('idle');
              setMessage('');
            }}
          >
            Send another
          </Button>
        </div>
      </Card>
    );
  }

  return (
    <Card className={styles.formCard}>
      <h2 className={styles.formTitle}>Send us a message</h2>
      <form onSubmit={onSubmit} className={styles.form} noValidate>
        <div className={styles.two}>
          <Input id="name" label="Name" placeholder="Your name" autoComplete="name" value={name} onChange={(e) => setName(e.target.value)} required />
          <Input id="email" label="Email" type="email" placeholder="you@studio.com" autoComplete="email" value={email} onChange={(e) => setEmail(e.target.value)} required />
        </div>
        <Field label="Topic" as="div" labelId="topic-label">
          <Dropdown items={TOPICS} value={topic} onChange={setTopic} placeholder="Pick a topic" error={!!error && !topic} />
        </Field>
        <Textarea
          id="message"
          label="Message"
          rows={6}
          placeholder="Tell us what's on your mind…"
          value={message}
          onChange={(e) => setMessage(e.target.value)}
          limits={[{ label: 'Max', max: 5000 }]}
          required
        />
        {error && (
          <InlineAlert tone="danger">
            <b>Not sent.</b> {error}
          </InlineAlert>
        )}
        <div className={styles.actions}>
          <span className={styles.hint}>Replies go to the address above.</span>
          <Button type="submit" loading={status === 'sending'}>
            {status === 'sending' ? 'Sending' : 'Send message'}
          </Button>
        </div>
      </form>
    </Card>
  );
}
