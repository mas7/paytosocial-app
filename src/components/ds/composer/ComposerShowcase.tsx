'use client';

import { useState } from 'react';

import { Button, Segmented } from '@/components/ds';
import { PLATFORM_NAMES } from '@/components/sections/hero-plan/platforms';

import Composer from './Composer';
import styles from './composer.module.css';
import type { ComposerAccount, ComposerAi, ComposerOptionsLoader, ComposerPayload, PublishStage } from './types';

const wait = (ms: number) => new Promise((r) => setTimeout(r, ms));

const ACCOUNTS: ComposerAccount[] = [
  {
    id: 'x1',
    platform: 'x',
    handle: '@alexm',
    sub: 'Profile',
    health: 'ok',
    initials: 'AM',
    displayName: 'Alex',
  },
  {
    id: 'li1',
    platform: 'li',
    handle: 'Alex Morgan',
    sub: 'Profile',
    health: 'ok',
    initials: 'AM',
    displayName: 'Alex Morgan',
  },
  {
    id: 'li2',
    platform: 'li',
    handle: 'PayToSocial',
    sub: 'Company page',
    health: 'ok',
    initials: 'PT',
    displayName: 'PayToSocial',
    organization: true,
  },
  {
    id: 'ig1',
    platform: 'ig',
    handle: '@paytosocial',
    sub: 'Token expires in 3d',
    health: 'warn',
    initials: 'PT',
    displayName: 'PayToSocial',
  },
  {
    id: 'fb1',
    platform: 'fb',
    handle: '@paytosocial',
    sub: 'Page',
    health: 'ok',
    initials: 'PT',
    displayName: 'PayToSocial',
  },
  {
    id: 'fb2',
    platform: 'fb',
    handle: 'Acme Studio',
    sub: 'Page',
    health: 'ok',
    initials: 'AS',
    displayName: 'Acme Studio',
  },
  {
    id: 'tt1',
    platform: 'tt',
    handle: '@paytosocial',
    sub: 'Creator',
    health: 'ok',
    initials: 'PT',
    displayName: 'PayToSocial',
  },
  { id: 'th1', platform: 'th', handle: '@alexm', sub: 'Personal', health: 'down', initials: 'AM' },
  {
    id: 'yt1',
    platform: 'yt',
    handle: '@paytosocial',
    sub: 'Channel · 812 subs',
    health: 'ok',
    initials: 'PT',
    displayName: 'PayToSocial',
  },
  {
    id: 'pi1',
    platform: 'pi',
    handle: '@paytosocial',
    sub: 'Business',
    health: 'ok',
    initials: 'PT',
    displayName: 'PayToSocial',
  },
  {
    id: 'sc1',
    platform: 'sc',
    handle: '@paytosocial',
    sub: 'Public Profile',
    health: 'ok',
    initials: 'PT',
    displayName: 'PayToSocial',
  },
];

const TEMPLATES = [
  {
    id: 'launch',
    name: 'Product launch',
    sub: 'Announcement',
    text: 'Something new just shipped 🚀\n\nSchedule to nine platforms for $49 a month — everything unlimited.\n\n#launch #socialmedia',
  },
  {
    id: 'tip',
    name: 'Weekly tip',
    sub: 'Educational',
    text: 'Weekly tip: batch your posts on Monday, then let the scheduler do the rest. Consistency beats volume. #marketingtips',
  },
  {
    id: 'bts',
    name: 'Behind the scenes',
    sub: 'Casual',
    text: 'A peek behind the curtain at how we ship — small team, tiny bills, big plans.',
  },
];

const INITIAL = {
  text: 'Stop paying per channel. PayToSocial is $49/month for everything — unlimited accounts, posts and team members. #buffer #socialmedia',
  media: [
    {
      id: 'm1',
      url: 'https://images.unsplash.com/photo-1497366216548-37526070297c?w=400&q=60&auto=format&fit=crop',
    },
    {
      id: 'm2',
      url: 'https://images.unsplash.com/photo-1531973576160-7125cd663d86?w=400&q=60&auto=format&fit=crop',
      video: true,
      duration: '0:42',
      progress: 64,
    },
  ],
};

const SCHEDULED: Record<string, number> = {
  '2026-09-08': 1,
  '2026-09-12': 2,
  '2026-09-15': 1,
  '2026-09-22': 3,
};

/** Canned assistant: every action answers after ~900ms with one or two rewrites of the current text. */
const AI: ComposerAi = {
  actions: ['Rewrite', 'Shorten', 'Hashtags', 'Punchier', 'Add CTA'],
  run: async (action, text) => {
    await wait(900);
    const base = text.trim() || 'Schedule unlimited posts for $49 a month.';
    const noTags = base.replace(/\s*#[\w]+/g, '').trim();
    switch (action) {
      case 'Rewrite':
        return [
          { title: 'Clearer', text: `${noTags}\n\nOne plan. Everything unlimited. Cancel anytime.` },
          {
            title: 'Warmer',
            text: `Quick one — ${noTags.charAt(0).toLowerCase()}${noTags.slice(1)} We built it because we were tired of the bill too.`,
          },
        ];
      case 'Shorten':
        return [{ title: 'Shorter', text: noTags.split(/(?<=[.!?])\s/)[0] }];
      case 'Hashtags':
        return [
          {
            title: 'With hashtags',
            text: `${noTags}\n\n#SocialMediaScheduling #UnlimitedPosts #BufferAlternative`,
          },
        ];
      case 'Punchier':
        return [
          {
            title: 'Punchier',
            text: `${noTags.replace(/[.!]$/, '')} — try it free for 30 days.`,
          },
        ];
      case 'Add CTA':
        return [
          { title: 'With CTA', text: `${noTags}\n\nTry it free for 30 days at paytosocial.com — no card required.` },
        ];
      default:
        return [{ title: `“${action}”`, text: `${noTags} ✨` }];
    }
  },
};

/** Canned option lists: two Pinterest boards (one with sections) and a creator who has turned off Duet. */
const OPTIONS: ComposerOptionsLoader = async (_accountId, name, params) => {
  await wait(400);
  if (name === 'boards') {
    return {
      available: true,
      reason: null,
      options: [
        { value: 'board-launches', label: 'Product launches' },
        { value: 'board-bts', label: 'Behind the scenes' },
      ],
    };
  }
  if (name === 'sections') {
    return params?.board_id === 'board-launches'
      ? { available: true, reason: null, options: [{ value: 'section-2026', label: '2026' }] }
      : { available: false, reason: 'This board has no sections.', options: [] };
  }
  return {
    available: true,
    reason: null,
    options: [
      { value: 'PUBLIC_TO_EVERYONE', label: 'Everyone' },
      { value: 'FOLLOWER_OF_CREATOR', label: 'Followers' },
      { value: 'SELF_ONLY', label: 'Only me' },
    ],
    creator: { nickname: 'PayToSocial', username: 'paytosocial', avatar_url: null, max_video_post_duration_sec: 600 },
    interactions: { comment_disabled: false, duet_disabled: true, stitch_disabled: false },
  };
};

/** Gallery: the live Composer with a scenario switch (X token) and fake AI + publish runners. */
export default function ComposerShowcase() {
  const [xToken, setXToken] = useState('yes');
  const [key, setKey] = useState(0);

  const accounts = ACCOUNTS.map((a) =>
    a.id === 'x1' && xToken === 'no' ? { ...a, health: 'down' as const } : a
  );

  const publish = async (payload: ComposerPayload, progress: (s: PublishStage) => void) => {
    const picked = accounts.filter((a) => payload.targets.some((t) => t.accountId === a.id));
    const acct = picked[0];
    await wait(500);
    const down = picked.find((a) => a.health === 'down');
    if (down)
      throw new Error(
        `${PLATFORM_NAMES[down.platform]} rejected the token. Reconnect and try again.`
      );
    if (payload.when === 'schedule') return;
    progress('publish');
    await wait(1400);
    progress('live');
    await wait(400);
    return {
      url: `https://${acct.platform === 'x' ? 'x.com' : `${PLATFORM_NAMES[acct.platform].toLowerCase()}.com`}/${acct.handle.slice(1)}`,
    };
  };

  return (
    <section id="composer" className={styles.section}>
      <div className={styles.sectionHead}>
        <div>
          <div className={styles.eyebrow}>COMPONENTS</div>
          <h2 className={styles.h2}>Composer</h2>
          <p className={styles.blurb}>
            Live. Pick one or more accounts (the counter follows the strictest network, each account
            gets its own settings panel, and the preview tabs switch between them), type, add media,
            choose now or later, then Publish — the button runs prepare → publish →
            live inline. Use the scenario switch to see the revoked-token state.
          </p>
        </div>
        <div className={styles.scenarios}>
          <span>
            X token
            <Segmented
              items={[
                { value: 'yes', label: 'Valid' },
                { value: 'no', label: 'Revoked' },
              ]}
              value={xToken}
              onChange={setXToken}
              aria-label="X token"
            />
          </span>
          <Button variant="secondary" size="sm" onClick={() => setKey((k) => k + 1)}>
            Reset composer
          </Button>
        </div>
      </div>

      <Composer
        key={key}
        accounts={accounts}
        templates={TEMPLATES}
        initial={INITIAL}
        scheduled={SCHEDULED}
        ai={AI}
        loadOptions={OPTIONS}
        onPublish={publish}
        onReconnect={() => setXToken('yes')}
      />

      <div className={styles.caption}>
        ⌘/Ctrl+↵ publishes. Threads is disconnected (disabled pill + tooltip); flip “X token” to
        Revoked to see the banner and a failed publish. Instagram, Pinterest and Snapchat need
        media; TikTok and YouTube need a video. Pinterest needs a board and TikTok a privacy level
        before publishing; their lists come from a canned loader here. YouTube, Pinterest and
        Snapchat previews are extrapolated — they are not on the artboard.
      </div>
    </section>
  );
}
