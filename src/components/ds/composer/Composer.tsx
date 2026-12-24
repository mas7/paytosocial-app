'use client';

import { useCallback, useEffect, useMemo, useRef, useState } from 'react';

import { Button, Dropdown, RadioCards, Tooltip } from '@/components/ds';
import {
  PLATFORM_COLORS,
  PLATFORM_NAMES,
  type PlatformKey,
  platformLogo,
} from '@/components/sections/hero-plan/platforms';

import AiPanel from './AiPanel';
import PlatformSettings, { HAS_SETTINGS } from './PlatformSettings';
import PublishProgress from './PublishProgress';
import SchedulePanel, { LONG_DATE, at, relTime } from './SchedulePanel';
import styles from './composer.module.css';
import {
  FacebookPreview,
  InstagramPreview,
  LinkedInPreview,
  PinterestPreview,
  type PreviewProps,
  SnapchatPreview,
  ThreadsPreview,
  TikTokPreview,
  XPreview,
  YouTubePreview,
} from './previews';
import {
  type ComposerAccount,
  type ComposerAi,
  type ComposerMedia,
  type ComposerOptionName,
  type ComposerOptionState,
  type ComposerOptionsLoader,
  type ComposerPayload,
  type ComposerSettings,
  type ComposerTarget,
  type ComposerTemplate,
  DEFAULT_SETTINGS,
  PLATFORM_LIMITS,
  type PublishStage,
} from './types';

export interface ComposerProps {
  accounts: ComposerAccount[];
  templates?: ComposerTemplate[];
  /** "New post" (default) or "Edit post" — changes the title and the primary label. */
  mode?: 'new' | 'edit';
  initial?: {
    /** Preselected accounts; defaults to the first healthy one. */
    accountIds?: string[];
    date?: Date;
    time?: string;
    timezone?: string;
    when?: 'now' | 'schedule';
    text?: string;
    media?: ComposerMedia[];
    /** Platform settings per account id. */
    settings?: Record<string, Partial<ComposerSettings>>;
  };
  /** `dateKey` → scheduled posts per day (dots in the date popover). */
  scheduled?: Record<string, number>;
  /** Runs the publish/schedule; call `progress` as the stages complete. Resolve with the live URL, throw to fail. */
  /** `queued` means the platforms will publish shortly (asynchronous delivery), so it is not live yet. */
  onPublish: (
    payload: ComposerPayload,
    progress: (stage: PublishStage) => void
  ) => Promise<{ url?: string; queued?: boolean } | void>;
  /** Omit to hide the Save draft button. Throw to show the error inline. */
  onSaveDraft?: (payload: ComposerPayload) => Promise<void> | void;
  /** Shows the Cancel button; also bound to Esc. */
  onCancel?: () => void;
  /** Fires once for each account the first time it is selected (including the initial selection). */
  onAccountChange?: (accountId: string, platform: PlatformKey) => void;
  /** Real upload: resolve with one URL per file (same order); `progress` is 0–100 for the batch. */
  onUpload?: (files: File[], progress: (pct: number) => void) => Promise<string[]>;
  onReconnect?: (accountId: string) => void;
  onConnectAnother?: () => void;
  /** Powers the AI panel; omit to hide the AI button. */
  ai?: ComposerAi;
  /**
   * Loads a channel's option lists: Pinterest boards (and a board's sections), and TikTok creator info, asked
   * for again every time a TikTok channel is picked. Without it TikTok offers every privacy level and
   * Pinterest has no boards to pick.
   */
  loadOptions?: ComposerOptionsLoader;
  /** Runtime clock override (galleries). */
  today?: Date;
}

const PREVIEW: Record<PlatformKey, (p: PreviewProps) => React.JSX.Element> = {
  x: XPreview,
  li: LinkedInPreview,
  ig: InstagramPreview,
  fb: FacebookPreview,
  tt: TikTokPreview,
  th: ThreadsPreview,
  yt: YouTubePreview,
  pi: PinterestPreview,
  sc: SnapchatPreview,
};

const NEEDS: Partial<Record<PlatformKey, 'media' | 'video'>> = {
  ig: 'media',
  pi: 'media',
  sc: 'media',
  tt: 'video',
  yt: 'video',
};
const MAX_MEDIA = 4;

/** "X", "X and LinkedIn", "X, LinkedIn and TikTok". */
function networkNames(keys: PlatformKey[]): string {
  const names = keys.map((k) => PLATFORM_NAMES[k]);
  return names.length <= 2 ? names.join(' and ') : `${names.slice(0, -1).join(', ')} and ${names.at(-1)}`;
}

type Status =
  | { kind: 'idle' }
  | { kind: 'busy'; stage: PublishStage }
  | { kind: 'done'; url?: string; queued?: boolean; when: 'now' | 'schedule' };

/**
 * Post composer: editor (accounts, content + counter, media, platform settings, now/schedule) on the left,
 * sticky live preview on the right. Footer runs idle → prepare → publish → live → done inline. ⌘/Ctrl+↵ publishes.
 * Several accounts can be selected: the counter and media rules follow the strictest selected network, each
 * account keeps its own platform settings, and the preview tabs switch between the selected accounts.
 */
export default function Composer({
  accounts,
  templates = [],
  mode = 'new',
  initial,
  scheduled,
  onPublish,
  onSaveDraft,
  onCancel,
  onAccountChange,
  onUpload,
  onReconnect,
  onConnectAnother,
  ai,
  loadOptions,
  today,
}: ComposerProps) {
  const now = useMemo(() => today ?? new Date(), [today]);
  const [selected, setSelected] = useState<string[]>(() => {
    const preset = initial?.accountIds?.filter((id) => accounts.some((a) => a.id === id));
    if (preset?.length) return preset;
    const first = accounts.find((a) => a.health !== 'down') ?? accounts[0];
    return first ? [first.id] : [];
  });
  const [focusId, setFocusId] = useState<string | null>(null);
  const [text, setText] = useState(initial?.text ?? '');
  const [media, setMedia] = useState<ComposerMedia[]>(initial?.media ?? []);
  const [templateId, setTemplateId] = useState<string | null>(null);
  const [settingsById, setSettingsById] = useState<Record<string, ComposerSettings>>(() =>
    Object.fromEntries(
      accounts.map((a) => [a.id, { ...DEFAULT_SETTINGS, ...initial?.settings?.[a.id] }])
    )
  );
  const [collapsed, setCollapsed] = useState<Set<string>>(() => new Set());
  const [optionsById, setOptionsById] = useState<Record<string, Partial<Record<ComposerOptionName, ComposerOptionState>>>>({});
  // The latest request per account and list, so a slow answer never overwrites a newer one.
  const optionRequests = useRef(new Map<string, number>());
  const [aiOpen, setAiOpen] = useState(false);
  const [when, setWhen] = useState<'now' | 'schedule'>(
    initial?.when ?? (initial?.date ? 'schedule' : 'now')
  );
  const [date, setDate] = useState(
    () => initial?.date ?? new Date(now.getFullYear(), now.getMonth(), now.getDate() + 1)
  );
  const [time, setTime] = useState(initial?.time ?? '09:00');
  const [timezone, setTimezone] = useState<string | null>(() => {
    if (initial?.timezone) return initial.timezone;
    try {
      return Intl.DateTimeFormat().resolvedOptions().timeZone;
    } catch {
      return null;
    }
  });
  const [status, setStatus] = useState<Status>({ kind: 'idle' });
  const [error, setError] = useState<string | null>(null);
  const [saved, setSaved] = useState<'none' | 'dirty' | 'saved'>('none');
  const run = useRef(0);
  const fileInput = useRef<HTMLInputElement>(null);
  const textarea = useRef<HTMLTextAreaElement>(null);
  const root = useRef<HTMLDivElement>(null);

  // Fake upload ticker for the gallery (no `onUpload`); real uploads report their own progress.
  useEffect(() => {
    if (onUpload || !media.some((m) => m.progress !== undefined && m.progress < 100)) return;
    const id = window.setInterval(
      () =>
        setMedia((ms) =>
          ms.map((m) => {
            if (m.progress === undefined || m.progress >= 100) return m;
            const next = m.progress + 12;
            return next >= 100 ? { ...m, progress: undefined } : { ...m, progress: next };
          })
        ),
      200
    );
    return () => window.clearInterval(id);
  }, [media, onUpload]);

  const selectedAccounts = useMemo(
    () => accounts.filter((a) => selected.includes(a.id)),
    [accounts, selected]
  );
  // The account shown in the preview: the chosen tab, else the first selected one.
  const account =
    selectedAccounts.find((a) => a.id === focusId) ??
    selectedAccounts[0] ??
    accounts.find((a) => a.health !== 'down') ??
    accounts[0];
  const platform: PlatformKey = account?.platform ?? 'x';
  const settings = (account && settingsById[account.id]) ?? DEFAULT_SETTINGS;

  const patchSettings = (id: string, patch: (current: ComposerSettings) => Partial<ComposerSettings>) =>
    setSettingsById((all) => {
      const current = all[id] ?? DEFAULT_SETTINGS;
      return { ...all, [id]: { ...current, ...patch(current) } };
    });

  const loadOption = useCallback(
    (id: string, name: ComposerOptionName, params?: { board_id: string }) => {
      if (!loadOptions) return;
      const key = `${id}:${name}`;
      const request = (optionRequests.current.get(key) ?? 0) + 1;
      optionRequests.current.set(key, request);
      setOptionsById((all) => ({ ...all, [id]: { ...all[id], [name]: { status: 'loading' } } }));
      loadOptions(id, name, params).then(
        (data) => {
          if (optionRequests.current.get(key) !== request) return;
          setOptionsById((all) => ({ ...all, [id]: { ...all[id], [name]: { status: 'ready', data } } }));
          if (name !== 'creator_info') return;
          // What the creator has turned off stays off, and only their current privacy levels can be chosen.
          setSettingsById((all) => {
            const current = all[id] ?? DEFAULT_SETTINGS;
            const off = data.interactions;
            const offered = data.options.some((o) => o.value === current.ttPrivacy);
            return {
              ...all,
              [id]: {
                ...current,
                ttPrivacy: offered ? current.ttPrivacy : null,
                ttComments: off?.comment_disabled ? false : current.ttComments,
                ttDuet: off?.duet_disabled ? false : current.ttDuet,
                ttStitch: off?.stitch_disabled ? false : current.ttStitch,
              },
            };
          });
        },
        (e: unknown) => {
          if (optionRequests.current.get(key) !== request) return;
          const message = e instanceof Error && e.message ? e.message : 'Could not load the options. Try again.';
          setOptionsById((all) => ({ ...all, [id]: { ...all[id], [name]: { status: 'error', message } } }));
        }
      );
    },
    [loadOptions]
  );

  /** Loads what a just-picked channel needs: TikTok creator info (fresh every time), Pinterest boards and the chosen board's sections. */
  const loadFor = useCallback(
    (a: ComposerAccount, current: ComposerSettings | undefined) => {
      if (a.platform === 'tt') loadOption(a.id, 'creator_info');
      if (a.platform === 'pi') {
        loadOption(a.id, 'boards');
        if (current?.piBoard) loadOption(a.id, 'sections', { board_id: current.piBoard });
      }
    },
    [loadOption]
  );

  const initialLoad = useRef(false);
  useEffect(() => {
    if (initialLoad.current) return;
    initialLoad.current = true;
    for (const a of selectedAccounts) loadFor(a, settingsById[a.id]);
    // Only the selection the composer opened with; later picks load in toggleAccount.
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, []);

  const changeSettings = (a: ComposerAccount, patch: Partial<ComposerSettings>) => {
    if ('piBoard' in patch) {
      // A section belongs to its board.
      patch = { ...patch, piSection: null };
      if (patch.piBoard) loadOption(a.id, 'sections', { board_id: patch.piBoard });
    }
    patchSettings(a.id, () => patch);
  };

  const reported = useRef(new Set<string>());
  useEffect(() => {
    for (const a of selectedAccounts) {
      if (reported.current.has(a.id)) continue;
      reported.current.add(a.id);
      onAccountChange?.(a.id, a.platform);
    }
  }, [selectedAccounts, onAccountChange]);

  const name = PLATFORM_NAMES[platform];
  const selectedPlatforms = [...new Set(selectedAccounts.map((a) => a.platform))];
  const networks = selectedPlatforms.length ? networkNames(selectedPlatforms) : name;
  const strictest = selectedPlatforms.reduce(
    (min, k) => (PLATFORM_LIMITS[k] < PLATFORM_LIMITS[min] ? k : min),
    selectedPlatforms[0] ?? platform
  );
  const limit = PLATFORM_LIMITS[strictest];
  const over = text.length - limit;
  const downAccount = selectedAccounts.find((a) => a.health === 'down');
  const hasVideo = media.some((m) => m.video);
  const unmet = selectedPlatforms.filter((k) =>
    NEEDS[k] === 'media' ? !media.length : NEEDS[k] === 'video' ? !hasVideo : false
  );
  const missing = unmet.length > 0;
  const uploading = media.some((m) => m.progress !== undefined && m.progress < 100);
  const needsBoard = selectedAccounts.some((a) => a.platform === 'pi' && !settingsById[a.id]?.piBoard);
  const needsTikTokPrivacy = selectedAccounts.some((a) => a.platform === 'tt' && !settingsById[a.id]?.ttPrivacy);
  const settingsReady = !needsBoard && !needsTikTokPrivacy;
  const canPrimary =
    selectedAccounts.length > 0 &&
    text.trim().length > 0 &&
    over <= 0 &&
    !missing &&
    !uploading &&
    settingsReady;
  const Preview = PREVIEW[platform];

  const toggleAccount = (id: string) => {
    if (selected.includes(id)) {
      setSelected((s) => s.filter((x) => x !== id));
    } else {
      setSelected((s) => [...s, id]);
      setFocusId(id);
      const picked = accounts.find((a) => a.id === id);
      if (picked) loadFor(picked, settingsById[id]);
    }
    setError(null);
  };

  const edit = (t: string) => {
    setText(t);
    setSaved('dirty');
    setError(null);
  };

  const insert = (snippet: string) => {
    const el = textarea.current;
    const s = el?.selectionStart ?? text.length;
    const e = el?.selectionEnd ?? text.length;
    edit(text.slice(0, s) + snippet + text.slice(e));
    requestAnimationFrame(() => {
      el?.focus();
      el?.setSelectionRange(s + snippet.length, s + snippet.length);
    });
  };

  const payload = (): ComposerPayload => ({
    targets: selectedAccounts.map<ComposerTarget>((a) => ({
      accountId: a.id,
      platform: a.platform,
      settings: settingsById[a.id] ?? DEFAULT_SETTINGS,
    })),
    text,
    media,
    when,
    ...(when === 'schedule' ? { date, time, timezone: timezone ?? undefined } : {}),
  });

  const publish = async () => {
    if (!canPrimary || status.kind !== 'idle') return;
    const token = ++run.current;
    setError(null);
    setAiOpen(false);
    setStatus({ kind: 'busy', stage: 'prepare' });
    try {
      const res = await onPublish(payload(), (stage) => {
        if (token === run.current) setStatus({ kind: 'busy', stage });
      });
      if (token === run.current) setStatus({ kind: 'done', url: res?.url, queued: res?.queued, when });
    } catch (e) {
      if (token !== run.current) return;
      setStatus({ kind: 'idle' });
      setError(
        e instanceof Error ? e.message : `${networks} did not accept the post.`
      );
    }
  };

  const cancel = () => {
    run.current++;
    setStatus({ kind: 'idle' });
  };

  const reset = () => {
    run.current++;
    setText('');
    setMedia([]);
    setTemplateId(null);
    setStatus({ kind: 'idle' });
    setError(null);
    setSaved('none');
  };

  // ⌘/Ctrl+↵ publishes, Esc cancels (unless a popover — AI panel, date picker, listbox — is open).
  const keys = useRef({ publish, onCancel, aiOpen });
  useEffect(() => {
    keys.current = { publish, onCancel, aiOpen };
  });
  useEffect(() => {
    const onKey = (e: globalThis.KeyboardEvent) => {
      if ((e.metaKey || e.ctrlKey) && e.key === 'Enter') {
        e.preventDefault();
        void keys.current.publish();
      } else if (e.key === 'Escape' && !keys.current.aiOpen && keys.current.onCancel) {
        if (root.current?.querySelector('[role="dialog"], [role="listbox"]')) return;
        keys.current.onCancel();
      }
    };
    document.addEventListener('keydown', onKey);
    return () => document.removeEventListener('keydown', onKey);
  }, []);

  const addFiles = (files: File[]) => {
    const room = MAX_MEDIA - media.length;
    const batch = files.slice(0, Math.max(0, room));
    if (!batch.length) return;
    const items: ComposerMedia[] = batch.map((f, i) => ({
      id: `${f.name}-${Date.now()}-${i}`,
      url: URL.createObjectURL(f),
      video: f.type.startsWith('video/'),
      progress: 0,
    }));
    const ids = new Set(items.map((m) => m.id));
    setMedia((ms) => [...ms, ...items]);
    setSaved('dirty');
    setError(null);
    if (!onUpload) return;
    onUpload(batch, (pct) =>
      setMedia((ms) =>
        ms.map((m) => (ids.has(m.id) ? { ...m, progress: Math.min(99, pct) } : m))
      )
    )
      .then((urls) =>
        setMedia((ms) =>
          ms.map((m) => {
            const i = items.findIndex((x) => x.id === m.id);
            return i < 0 ? m : { ...m, url: urls[i] ?? m.url, progress: undefined };
          })
        )
      )
      .catch(() => {
        setMedia((ms) => ms.filter((m) => !ids.has(m.id)));
        setError('Upload failed. Try again with a smaller file.');
      });
  };

  const saveDraft = async () => {
    if (!onSaveDraft) return;
    try {
      await onSaveDraft(payload());
      setSaved('saved');
    } catch (e) {
      setError(e instanceof Error ? e.message : 'Could not save the draft.');
    }
  };

  // footer hint
  const hint =
    selectedAccounts.length === 0
      ? { dot: 'var(--ink-400)', text: 'Pick at least one account', color: 'var(--ink-500)' }
      : needsBoard
        ? { dot: 'var(--warning)', text: 'Choose a board', color: 'var(--ink-600)' }
        : needsTikTokPrivacy
          ? { dot: 'var(--warning)', text: 'Choose who can view this TikTok video', color: 'var(--ink-600)' }
          : downAccount && when === 'now'
        ? { dot: 'var(--danger)', text: 'Account disconnected — reconnect to publish', color: 'var(--danger)' }
        : null;

  const savedLabel =
    saved === 'saved'
      ? 'Saved just now'
      : saved === 'dirty'
        ? 'Unsaved changes'
        : 'Draft · not saved';
  const previewAccount = account
    ? {
        initials: account.initials,
        handle: account.handle,
        displayName: account.displayName ?? account.handle.replace(/^@/, ''),
        sub: account.sub,
        organization: account.organization,
      }
    : { initials: '?', handle: '@you', displayName: 'You', sub: '' };
  const previewDate = when === 'schedule' ? at(date, time) : null;
  const needNote = unmet.some((k) => NEEDS[k] === 'video') ? 'a video' : 'an image or video';

  return (
    <div ref={root} className={styles.card}>
      {/* LEFT: editor */}
      <div className={styles.editor}>
        <div className={styles.head}>
          <div className={styles.headTitle}>
            <div>{mode === 'edit' ? 'Edit post' : 'New post'}</div>
            <span>{savedLabel}</span>
          </div>
          <div className={styles.headActions}>
            {templates.length > 0 && (
              <Dropdown
                className={styles.tmpl}
                items={templates.map((t) => ({ value: t.id, label: t.name, sub: t.sub }))}
                value={templateId}
                placeholder="Template"
                onChange={(v) => {
                  setTemplateId(v);
                  edit(templates.find((t) => t.id === v)?.text ?? text);
                }}
              />
            )}
            {ai && (
              <button
                type="button"
                data-ai-toggle
                className={`${styles.aiBtn} ${aiOpen ? styles.aiBtnOn : ''}`}
                title="Ask AI"
                aria-expanded={aiOpen}
                onClick={() => setAiOpen((o) => !o)}
              >
                <svg
                  width="14"
                  height="14"
                  viewBox="0 0 16 16"
                  fill={aiOpen ? 'var(--info)' : 'currentColor'}
                  aria-hidden="true"
                >
                  <path d="M8 1l1.8 4.7L14.5 7.5l-4.7 1.8L8 14l-1.8-4.7L1.5 7.5l4.7-1.8z" />
                </svg>
                AI
              </button>
            )}
            {ai && aiOpen && (
              <AiPanel
                ai={ai}
                text={text}
                limit={limit}
                platformName={networks}
                platforms={selectedPlatforms}
                onApply={edit}
                onClose={() => setAiOpen(false)}
              />
            )}
          </div>
        </div>

        {downAccount && (
          <div className={styles.banner} role="alert">
            <span className={styles.bannerIcon}>!</span>
            <span style={{ flex: 1 }}>
              <b>
                {downAccount.handle} on {PLATFORM_NAMES[downAccount.platform]} is disconnected.
              </b>{' '}
              You can save a draft or schedule, but it won&apos;t publish until you reconnect.
            </span>
            <button
              type="button"
              className={styles.bannerBtn}
              onClick={() => onReconnect?.(downAccount.id)}
            >
              Reconnect
            </button>
          </div>
        )}

        <div className={styles.body}>
          {/* account picker */}
          <div className={styles.block}>
            <div className={styles.blockHead}>
              <span className={styles.label}>Post to</span>
              <a
                className={styles.link}
                href="#connect"
                onClick={(e) => {
                  e.preventDefault();
                  onConnectAnother?.();
                }}
              >
                Connect another
              </a>
            </div>
            <div className={styles.pills} role="group" aria-label="Post to">
              {accounts.map((a) => {
                const isDown = a.health === 'down';
                const isOn = selected.includes(a.id);
                const pill = (
                  <button
                    key={a.id}
                    type="button"
                    role="checkbox"
                    aria-checked={isOn}
                    aria-label={`${a.handle} on ${PLATFORM_NAMES[a.platform]}${isDown ? ', disconnected' : ''}`}
                    aria-disabled={isDown || undefined}
                    className={[
                      styles.pill,
                      isOn ? styles.pillOn : '',
                      isDown ? styles.pillDown : '',
                    ]
                      .filter(Boolean)
                      .join(' ')}
                    // A disconnected account can be removed from a post but not added to one.
                    onClick={() => (!isDown || isOn) && toggleAccount(a.id)}
                  >
                    <span className={styles.pillAvatar}>
                      {a.avatarUrl ? (
                        // eslint-disable-next-line @next/next/no-img-element -- channel avatars come from each network's CDN
                        <img src={a.avatarUrl} alt="" />
                      ) : (
                        <span>{a.initials}</span>
                      )}
                      <span
                        className={styles.pillBadge}
                        style={{ background: PLATFORM_COLORS[a.platform] }}
                      >
                        {platformLogo(a.platform, undefined, 8)}
                      </span>
                    </span>
                    <span className={styles.pillText}>
                      <span className={styles.pillHandle}>{a.handle}</span>
                      <span
                        className={[
                          styles.pillSub,
                          a.health === 'warn' ? styles.pillSubWarn : '',
                          isDown ? styles.pillSubDown : '',
                        ]
                          .filter(Boolean)
                          .join(' ')}
                      >
                        {isDown ? 'Disconnected' : a.sub}
                      </span>
                    </span>
                  </button>
                );
                return isDown ? (
                  <Tooltip
                    key={a.id}
                    content={`${PLATFORM_NAMES[a.platform]} token was revoked. Reconnect to post here.`}
                  >
                    {pill}
                  </Tooltip>
                ) : (
                  pill
                );
              })}
            </div>
          </div>

          {/* content */}
          <div className={styles.block}>
            <div className={styles.blockHead}>
              <span className={styles.label}>Content</span>
              <span
                className={[
                  styles.count,
                  over > 0 ? styles.countOver : text.length > limit * 0.9 ? styles.countWarn : '',
                ]
                  .filter(Boolean)
                  .join(' ')}
                aria-live="polite"
              >
                {text.length}/{limit}
              </span>
            </div>
            <div className={`${styles.editorBox} ${over > 0 ? styles.editorBoxOver : ''}`}>
              <textarea
                ref={textarea}
                className={styles.textarea}
                value={text}
                onChange={(e) => edit(e.target.value)}
                rows={6}
                placeholder={`What's happening on ${name}?`}
                aria-label="Post content"
                aria-invalid={over > 0 || undefined}
              />
              <div className={styles.toolbar}>
                <button
                  type="button"
                  className={styles.tool}
                  title="Add image or video"
                  onClick={() => fileInput.current?.click()}
                >
                  <svg
                    width="15"
                    height="15"
                    viewBox="0 0 16 16"
                    fill="none"
                    stroke="currentColor"
                    strokeWidth="1.6"
                    aria-hidden="true"
                  >
                    <rect x="2" y="3" width="12" height="10" rx="1.5" />
                    <circle cx="6" cy="7" r="1.3" />
                    <path d="M14 11l-3.5-3.5L5 13" />
                  </svg>
                  Media
                </button>
                <button type="button" className={styles.tool} onClick={() => insert('✨')}>
                  <svg
                    width="15"
                    height="15"
                    viewBox="0 0 16 16"
                    fill="none"
                    stroke="currentColor"
                    strokeWidth="1.6"
                    aria-hidden="true"
                  >
                    <circle cx="8" cy="8" r="6" />
                    <path d="M5.5 9.5s1 1.5 2.5 1.5 2.5-1.5 2.5-1.5M6 6h.01M10 6h.01" />
                  </svg>
                  Emoji
                </button>
                <button
                  type="button"
                  className={styles.tool}
                  onClick={() => insert(text && !text.endsWith(' ') ? ' #' : '#')}
                >
                  <span className={styles.toolHash}>#</span>Hashtag
                </button>
                <span className={styles.limitNote}>
                  {missing
                    ? `${networkNames(unmet)} ${unmet.length === 1 ? 'needs' : 'need'} ${needNote}`
                    : `${networks} · ${limit.toLocaleString()} characters`}
                </span>
              </div>
            </div>
            {over > 0 && (
              <div className={styles.overMsg} role="alert">
                <svg
                  width="12"
                  height="12"
                  viewBox="0 0 16 16"
                  fill="none"
                  stroke="currentColor"
                  strokeWidth="1.6"
                  aria-hidden="true"
                >
                  <circle cx="8" cy="8" r="6.5" />
                  <path d="M8 5v3.5M8 11h.01" />
                </svg>
                {over} characters over the {PLATFORM_NAMES[strictest]} limit. Trim it or split into a thread.
              </div>
            )}
          </div>

          {/* media */}
          <div className={styles.media}>
            {media.map((m) => (
              <div key={m.id} className={styles.tile} style={{ backgroundImage: `url(${m.url})` }}>
                {m.video && m.duration && <span className={styles.tileDur}>{m.duration}</span>}
                {m.progress !== undefined && m.progress < 100 && (
                  <div
                    className={styles.tileUploading}
                    role="progressbar"
                    aria-valuenow={m.progress}
                    aria-valuemin={0}
                    aria-valuemax={100}
                  >
                    <div className={styles.tileTrack}>
                      <div className={styles.tileFill} style={{ width: `${m.progress}%` }} />
                    </div>
                  </div>
                )}
                <button
                  type="button"
                  className={styles.tileRemove}
                  aria-label="Remove media"
                  onClick={() => setMedia((ms) => ms.filter((x) => x.id !== m.id))}
                >
                  ×
                </button>
              </div>
            ))}
            {media.length < MAX_MEDIA && (
              <button
                type="button"
                className={styles.tileAdd}
                onClick={() => fileInput.current?.click()}
              >
                <svg
                  width="16"
                  height="16"
                  viewBox="0 0 16 16"
                  fill="none"
                  stroke="currentColor"
                  strokeWidth="1.8"
                  aria-hidden="true"
                >
                  <path d="M8 3v10M3 8h10" />
                </svg>
                Add
              </button>
            )}
            <input
              ref={fileInput}
              type="file"
              accept="image/*,video/*"
              multiple
              className={styles.fileInput}
              onChange={(e) => {
                addFiles(Array.from(e.target.files ?? []));
                e.target.value = '';
              }}
            />
          </div>

          {selectedAccounts
            .filter((a) => HAS_SETTINGS.has(a.platform))
            .map((a) => (
              <PlatformSettings
                key={a.id}
                account={a}
                settings={settingsById[a.id] ?? DEFAULT_SETTINGS}
                options={optionsById[a.id]}
                canLoad={!!loadOptions}
                onChange={(patch) => changeSettings(a, patch)}
                open={!collapsed.has(a.id)}
                onToggle={() =>
                  setCollapsed((c) => {
                    const next = new Set(c);
                    if (next.has(a.id)) next.delete(a.id);
                    else next.add(a.id);
                    return next;
                  })
                }
              />
            ))}

          {/* timing */}
          <div className={styles.block}>
            <span className={styles.label}>When</span>
            <RadioCards
              className={styles.when}
              value={when}
              onChange={(v) => setWhen(v as 'now' | 'schedule')}
              options={[
                { value: 'now', label: 'Now', sub: 'Publishes as soon as you confirm' },
                { value: 'schedule', label: 'Schedule', sub: 'Pick a date, time and zone' },
              ]}
            />
            {when === 'schedule' && (
              <SchedulePanel
                date={date}
                time={time}
                timezone={timezone}
                dots={scheduled}
                platformName={networks}
                today={now}
                onChange={(p) => {
                  if (p.date) setDate(p.date);
                  if (p.time) setTime(p.time);
                  if (p.timezone) setTimezone(p.timezone);
                }}
              />
            )}
          </div>
        </div>

        {/* footer */}
        <div className={styles.foot}>
          {error && status.kind === 'idle' && (
            <div className={styles.overMsg} role="alert">
              <svg
                width="12"
                height="12"
                viewBox="0 0 16 16"
                fill="none"
                stroke="currentColor"
                strokeWidth="1.6"
                aria-hidden="true"
              >
                <circle cx="8" cy="8" r="6.5" />
                <path d="M8 5v3.5M8 11h.01" />
              </svg>
              {error}
            </div>
          )}
          {status.kind === 'idle' && (
            <div className={styles.footRow}>
              {hint && (
                <div className={styles.cost} style={{ color: hint.color }}>
                  <span className={styles.costDot} style={{ background: hint.dot }} />
                  {hint.text}
                </div>
              )}
              <div className={styles.footActions}>
                {onCancel && (
                  <Button variant="ghost" onClick={onCancel}>
                    Cancel
                    <kbd className={`${styles.kbd} ${styles.kbdMuted}`}>esc</kbd>
                  </Button>
                )}
                {onSaveDraft && (
                  <Button variant="ghost" disabled={selectedAccounts.length === 0 || !settingsReady} onClick={() => void saveDraft()}>
                    Save draft
                  </Button>
                )}
                <Button disabled={!canPrimary} onClick={() => void publish()}>
                  {mode === 'edit' ? 'Save changes' : when === 'now' ? 'Publish now' : 'Schedule'}
                  <kbd className={styles.kbd}>⌘↵</kbd>
                </Button>
              </div>
            </div>
          )}
          {status.kind === 'busy' && when === 'now' && (
            <PublishProgress
              stage={status.stage === 'prepare' ? 'preparing' : status.stage === 'publish' ? 'publishing' : 'live'}
              network={networks}
              onCancel={cancel}
            />
          )}
          {status.kind === 'busy' && when === 'schedule' && (
            <div className={styles.footRow}>
              <Button loading variant="secondary" size="sm">
                Scheduling…
              </Button>
              <Button variant="ghost" size="sm" onClick={cancel}>
                Cancel
              </Button>
            </div>
          )}
          {status.kind === 'done' && (
            <div className={styles.done} role="status">
              <span className={styles.doneTick}>
                <svg
                  width="14"
                  height="14"
                  viewBox="0 0 10 10"
                  fill="none"
                  stroke="#fff"
                  strokeWidth="1.8"
                  aria-hidden="true"
                >
                  <path d="M2 5l2.2 2.2L8 3" />
                </svg>
              </span>
              <div className={styles.doneText}>
                <div>
                  {status.when === 'now'
                    ? `${status.queued ? 'Publishing' : 'Published'} to ${networks}`
                    : `Scheduled for ${LONG_DATE.format(date)} · ${time}`}
                </div>
                <div>
                  {status.when === 'now'
                    ? status.queued
                      ? 'Each account shows its result on the post'
                      : 'Live now'
                    : relTime(at(date, time), now)}
                </div>
              </div>
              <Button
                variant="secondary"
                size="sm"
                href={status.when === 'now' ? (status.url ?? '#') : '#calendar'}
                target={status.url ? '_blank' : undefined}
              >
                {status.when === 'now'
                  ? selectedPlatforms.length > 1
                    ? 'View post'
                    : `View on ${name}`
                  : 'View in calendar'}
                <svg
                  width="10"
                  height="10"
                  viewBox="0 0 16 16"
                  fill="none"
                  stroke="currentColor"
                  strokeWidth="1.8"
                  aria-hidden="true"
                >
                  <path d="M5 11l6-6M6 5h5v5" />
                </svg>
              </Button>
              <Button size="sm" onClick={reset}>
                New post
              </Button>
            </div>
          )}
        </div>
      </div>

      {/* RIGHT: preview */}
      <div className={styles.preview}>
        <div className={styles.previewSticky}>
          <div className={styles.previewHead}>
            <b>Preview</b>
            <div className={styles.pvTabs} role="tablist" aria-label="Preview platform">
              {selectedAccounts.map((a) => (
                <button
                  key={a.id}
                  type="button"
                  role="tab"
                  aria-selected={a.id === account?.id}
                  title={`${PLATFORM_NAMES[a.platform]} · ${a.handle}`}
                  className={`${styles.pvTab} ${a.id === account?.id ? styles.pvTabOn : ''}`}
                  style={{ background: PLATFORM_COLORS[a.platform] }}
                  onClick={() => setFocusId(a.id)}
                >
                  {platformLogo(a.platform, undefined, 10)}
                </button>
              ))}
            </div>
            <span className={styles.pvName}>{name}</span>
          </div>
          <div className={styles.previewBody}>
            <div className={styles.previewFrame} key={account?.id ?? platform}>
              <Preview text={text} media={media} account={previewAccount} date={previewDate} settings={settings} />
            </div>
          </div>
        </div>
      </div>
    </div>
  );
}
