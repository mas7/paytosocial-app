'use client';

import { useState } from 'react';

import type { PlatformKey } from '@/components/sections/hero-plan/platforms';

import type { PostStatus } from '../StatusChip';
import Calendar from './Calendar';
import PostCard from './PostCard';
import type { CalendarPost } from './types';

const IMG = {
  studio:
    'https://images.unsplash.com/photo-1497366216548-37526070297c?w=800&q=80&auto=format&fit=crop',
  workshop:
    'https://images.unsplash.com/photo-1531973576160-7125cd663d86?w=800&q=80&auto=format&fit=crop',
  coffee:
    'https://images.unsplash.com/photo-1495474472287-4d71bcdd2085?w=800&q=80&auto=format&fit=crop',
};

const TODAY = new Date(2026, 8, 16, 10, 42);

const P = (
  id: number,
  day: number,
  time: string,
  platform: PlatformKey,
  status: PostStatus,
  title: string,
  account: string,
  extra: Partial<CalendarPost> = {}
): CalendarPost => ({
  id,
  date: new Date(2026, 8, day),
  time,
  platform,
  status,
  title,
  account,
  body: `${title}.`,
  ...extra,
});

/** September 2026 sample set from the design project. */
const SAMPLE: CalendarPost[] = [
  P(1, 1, '08:00', 'li', 'published', 'September changelog', 'Acme Studio'),
  P(2, 2, '11:15', 'fb', 'published', 'Customer story: Northbank', 'Acme Studio', {
    imageUrl: IMG.coffee,
  }),
  P(3, 2, '18:00', 'tt', 'failed', 'Cut 2 · workshop recap', '@acme', {
    error: 'TikTok is disconnected.',
    imageUrl: IMG.workshop,
  }),
  P(4, 3, '09:00', 'ig', 'published', 'Behind the scenes', '@acme.studio', {
    body: 'Behind the scenes: the new studio. Swipe for the before.',
    imageUrl: IMG.studio,
  }),
  P(5, 4, '10:00', 'x', 'published', 'Founder AMA', '@acme'),
  P(6, 7, '09:30', 'li', 'published', 'Why one flat plan', 'Acme Studio'),
  P(7, 8, '14:00', 'x', 'published', 'Pricing math thread', '@acme'),
  P(8, 9, '12:00', 'ig', 'published', 'Studio dog', '@acme.studio'),
  P(9, 10, '16:30', 'yt', 'published', 'Workshop recording', 'Acme Studio'),
  P(10, 11, '09:00', 'x', 'published', 'Weekly changelog', '@acme'),
  P(11, 12, '14:30', 'li', 'scheduled', "We're hiring a designer", 'Acme Studio'),
  P(12, 14, '09:00', 'x', 'published', 'Three lessons from Q3', '@acme'),
  P(13, 14, '13:00', 'th', 'published', 'Threads version', '@acme'),
  P(14, 15, '10:00', 'pi', 'draft', 'Moodboard pins', 'Acme Studio'),
  P(15, 16, '08:30', 'x', 'published', 'Office is open again', '@acme'),
  P(16, 16, '11:15', 'fb', 'publishing', 'Customer story · part 2', 'Acme Studio'),
  P(17, 16, '13:00', 'li', 'scheduled', 'Case study: 30 posts', 'Acme Studio'),
  P(18, 16, '15:00', 'ig', 'scheduled', 'Reel: pricing in 15s', '@acme.studio'),
  P(19, 17, '17:00', 'tt', 'scheduled', 'Duet reaction', '@acme'),
  P(20, 17, '09:00', 'x', 'scheduled', 'FAQ answers', '@acme'),
  P(21, 18, '12:00', 'ig', 'scheduled', 'Carousel: 5 mistakes', '@acme.studio'),
  P(22, 18, '17:00', 'tt', 'scheduled', 'Workshop teaser', '@acme'),
  P(23, 21, '09:00', 'li', 'scheduled', 'What shipped last week', 'Acme Studio'),
  P(24, 24, '10:00', 'fb', 'scheduled', 'Office hours Thursday', 'Acme Studio'),
  P(25, 28, '09:00', 'li', 'scheduled', 'Q3 numbers', 'Acme Studio'),
  P(26, 30, '11:00', 'x', 'scheduled', 'Month-end recap', '@acme'),
];

const CARDS: CalendarPost[] = [
  P(101, 3, '09:00', 'ig', 'published', 'Behind the scenes', '@acme.studio', {
    body: 'Behind the scenes: the new studio. Swipe for the before.',
    imageUrl: IMG.studio,
  }),
  P(102, 2, '18:00', 'tt', 'failed', 'Cut 2 · workshop recap', '@acme', {
    body: 'Cut 2 · workshop recap. Full version on YouTube.',
    error: 'TikTok rejected the video: longer than 10 minutes.',
    imageUrl: IMG.workshop,
  }),
  P(103, 12, '14:30', 'li', 'scheduled', "We're hiring a product designer", 'Acme Studio', {
    body: "We're hiring a product designer. Remote, four-day week, real ownership.",
  }),
  P(104, 16, '11:15', 'fb', 'publishing', 'Customer story: Northbank Coffee', 'Acme Studio', {
    imageUrl: IMG.coffee,
  }),
];

const eyebrow = {
  fontFamily: 'var(--font-mono)',
  fontSize: 12,
  color: 'var(--ink-500)',
  marginBottom: 8,
};
const caption = { fontSize: 12, color: 'var(--ink-500)' };
const noteGrid = {
  display: 'grid',
  gridTemplateColumns: 'repeat(auto-fit, minmax(240px, 1fr))',
  gap: 16,
  fontSize: 12,
  color: 'var(--ink-500)',
  lineHeight: 1.6,
};
const b = { fontWeight: 600, color: 'var(--ink-700)' };

export default function CalendarShowcase() {
  const [posts, setPosts] = useState(SAMPLE);
  const move = (id: CalendarPost['id'], date: Date) =>
    setPosts((ps) => ps.map((p) => (p.id === id ? { ...p, date } : p)));
  const retry = (id: CalendarPost['id']) =>
    setPosts((ps) =>
      ps.map((p) => (p.id === id ? { ...p, status: 'scheduled', error: undefined } : p))
    );

  return (
    <section
      id="calendar"
      style={{ display: 'flex', flexDirection: 'column', gap: 28, scrollMarginTop: 40 }}
    >
      <div>
        <div style={eyebrow}>COMPONENTS</div>
        <h2 className="ds-heading-lg" style={{ margin: 0 }}>
          Calendar
        </h2>
        <p
          style={{
            margin: '8px 0 0',
            fontSize: 14,
            color: 'var(--ink-500)',
            maxWidth: 760,
            lineHeight: 1.55,
          }}
        >
          Live. Switch month / week, page with ‹ ›, click a chip for its detail, drag a chip to
          another day to reschedule (published posts don&apos;t move), click an empty day to
          schedule there, open &quot;+N more&quot; on busy days. Colour is the platform, shape is
          the status.
        </p>
      </div>

      <Calendar posts={posts} today={TODAY} onMove={move} onRetry={retry} />

      <div style={noteGrid}>
        <div>
          <b style={b}>Cell anatomy.</b> Day number top-right (today = filled brand circle), up
          to 3 chips, then &quot;+N more&quot;.
          Empty cells reveal &quot;Schedule here&quot; on hover. Other-month days are muted and not
          droppable.
        </div>
        <div>
          <b style={b}>Chip anatomy.</b> Platform mark · time · title · trailing icon (spinner while
          publishing, ! on failure, ✓ published). Solid = published, outline = scheduled, dashed =
          draft, red = failed. Published chips are not draggable.
        </div>
        <div>
          <b style={b}>Week view.</b> 07:00–20:00 in 56px hours, chips placed by time, now-line on
          today. Toolbar shows the visible range&apos;s post count. Mobile collapses to a
          single-day agenda list.
        </div>
      </div>

      <div
        style={{
          display: 'grid',
          gridTemplateColumns: 'repeat(auto-fit, minmax(260px, 1fr))',
          gap: 24,
          alignItems: 'start',
        }}
      >
        <div style={{ display: 'flex', flexDirection: 'column', gap: 12 }}>
          <PostCard post={CARDS[0]} onClick={() => {}} />
          <div style={caption}>Post card · with media · hover lift</div>
        </div>
        <div style={{ display: 'flex', flexDirection: 'column', gap: 12 }}>
          <PostCard post={CARDS[1]} onRetry={() => {}} onEdit={() => {}} />
          <div style={caption}>Post card · failed with inline error</div>
        </div>
        <div style={{ display: 'flex', flexDirection: 'column', gap: 12 }}>
          <PostCard post={CARDS[2]} />
          <PostCard post={CARDS[3]} compact />
          <div style={caption}>Post card · scheduled · compact row (agenda / mobile)</div>
        </div>
      </div>
    </section>
  );
}
