'use client';

import { Dropdown, Segmented, Toggle } from '@/components/ds';
import {
  PLATFORM_COLORS,
  PLATFORM_NAMES,
  platformLogo,
} from '@/components/sections/hero-plan/platforms';

import styles from './composer.module.css';
import {
  type ComposerAccount,
  type ComposerOptionName,
  type ComposerOptionState,
  type ComposerSettings,
  TIKTOK_PRIVACY_LABELS,
  type TikTokPrivacyLevel,
} from './types';

interface Props {
  account: ComposerAccount;
  settings: ComposerSettings;
  onChange: (patch: Partial<ComposerSettings>) => void;
  /** Option lists loaded for this channel (Pinterest boards and sections, TikTok creator info). */
  options?: Partial<Record<ComposerOptionName, ComposerOptionState>>;
  /** False when the composer has no options loader (a gallery): TikTok then offers every privacy level. */
  canLoad?: boolean;
  open: boolean;
  onToggle: () => void;
}

/** Each interaction toggle, and the creator_info flag that turns it off for good. */
const TT_TOGGLES: [keyof ComposerSettings & `tt${string}`, string, string, string | null][] = [
  ['ttComments', 'Allow comments', 'Viewers can reply under the video', 'comment_disabled'],
  ['ttDuet', 'Allow Duet', 'Others can duet with your video', 'duet_disabled'],
  ['ttStitch', 'Allow Stitch', 'Others can stitch your video', 'stitch_disabled'],
  ['ttBranded', 'Branded content', 'Disclose a paid partnership', null],
];

const ALL_TT_LEVELS = Object.entries(TIKTOK_PRIVACY_LABELS).map(([value, label]) => ({ value, label }));

const IG_TYPES = [
  { value: 'post', label: 'Post' },
  { value: 'reel', label: 'Reel' },
  { value: 'story', label: 'Story' },
] as const;
const IG_NOTE: Record<ComposerSettings['igType'], string> = {
  post: 'Square or 4:5 image or video · up to 10 items',
  reel: 'One vertical video, 3s to 90s · shown on your grid',
  story: 'One vertical image or video · disappears after 24 hours',
};

const YT_PRIVACY = [
  { value: 'public', label: 'Public' },
  { value: 'unlisted', label: 'Unlisted' },
  { value: 'private', label: 'Private' },
] as const;
const YT_NOTE: Record<ComposerSettings['ytPrivacy'], string> = {
  public: 'Anyone can find and watch it',
  unlisted: 'Only people with the link can watch it',
  private: 'Only you can watch it',
};

/** Which platforms have a settings accordion. A Facebook Page or LinkedIn Company page is its own channel, so neither needs one. */
export const HAS_SETTINGS = new Set(['tt', 'sc', 'ig', 'pi', 'yt']);

const ready = (state: ComposerOptionState | undefined) => (state?.status === 'ready' ? state.data : null);
const failed = (state: ComposerOptionState | undefined) => (state?.status === 'error' ? state.message : undefined);

/**
 * Per-platform accordion under the editor: the Pinterest board and section, YouTube privacy, TikTok privacy
 * (only the creator's own levels, none chosen by default) and interactions, the Instagram post type, and the
 * Snapchat note. A list that failed to load shows its error here.
 */
export default function PlatformSettings({ account, settings, onChange, options = {}, canLoad = true, open, onToggle }: Props) {
  const k = account.platform;
  const boards = ready(options.boards);
  const sections = ready(options.sections);
  const creator = ready(options.creator_info);
  const ttLevels = canLoad ? (creator?.options ?? []) : ALL_TT_LEVELS;
  const ttLabel = ttLevels.find((o) => o.value === settings.ttPrivacy)?.label;

  const summary =
    k === 'tt'
      ? `${ttLabel ?? 'Who can view not chosen'} · comments ${settings.ttComments ? 'on' : 'off'}`
      : k === 'pi'
        ? (boards?.options.find((o) => o.value === settings.piBoard)?.label ?? 'No board chosen')
        : k === 'yt'
          ? YT_PRIVACY.find((p) => p.value === settings.ytPrivacy)?.label
          : k === 'sc'
            ? 'Public Profile only'
            : IG_TYPES.find((t) => t.value === settings.igType)?.label;

  return (
    <div className={styles.settings} role="group" aria-label={`${PLATFORM_NAMES[k]} settings for ${account.handle}`}>
      <button type="button" className={styles.settingsHead} onClick={onToggle} aria-expanded={open}>
        <span className={styles.settingsIcon} style={{ background: PLATFORM_COLORS[k] }}>
          {platformLogo(k, undefined, 10)}
        </span>
        {PLATFORM_NAMES[k]} settings
        <span className={styles.settingsSummary}>
          {account.handle} · {summary}
        </span>
        <svg
          className={`${styles.settingsChevron} ${open ? styles.settingsChevronOpen : ''}`}
          width="14"
          height="14"
          viewBox="0 0 16 16"
          fill="none"
          stroke="#64748B"
          strokeWidth="1.8"
          aria-hidden="true"
        >
          <path d="M4 6l4 4 4-4" />
        </svg>
      </button>
      {open && (
        <div className={styles.settingsBody}>
          {k === 'pi' && (
            <div className={styles.piGrid}>
              <div className={styles.dd34}>
                <Dropdown
                  label="Board"
                  items={boards?.options ?? []}
                  value={settings.piBoard}
                  placeholder={options.boards?.status === 'loading' ? 'Loading boards…' : 'Select a board'}
                  searchable={(boards?.options.length ?? 0) > 8}
                  disabled={!boards?.available}
                  error={failed(options.boards) ?? (boards && !boards.available ? (boards.reason ?? undefined) : undefined)}
                  onChange={(v) => onChange({ piBoard: v })}
                />
              </div>
              <div className={styles.dd34}>
                <Dropdown
                  label="Section"
                  items={[{ value: '', label: 'No section' }, ...(sections?.options ?? [])]}
                  value={settings.piSection ?? ''}
                  placeholder={options.sections?.status === 'loading' ? 'Loading sections…' : 'No section'}
                  helper="Optional"
                  disabled={!settings.piBoard || !sections}
                  error={failed(options.sections)}
                  onChange={(v) => onChange({ piSection: v || null })}
                />
              </div>
            </div>
          )}
          {k === 'yt' && (
            <div className={styles.settingsField}>
              <span className={styles.label}>Privacy</span>
              <Segmented
                items={[...YT_PRIVACY]}
                value={settings.ytPrivacy}
                onChange={(v) => onChange({ ytPrivacy: v })}
                aria-label="Privacy"
              />
              <span className={styles.settingsNote}>{YT_NOTE[settings.ytPrivacy]}</span>
            </div>
          )}
          {k === 'tt' && (
            <div className={styles.ttGrid}>
              {creator?.creator?.nickname && (
                <div className={styles.ttCreator}>
                  <span>{`Posting as ${creator.creator.nickname}`}</span>
                  {creator.creator.username && <span>@{creator.creator.username}</span>}
                </div>
              )}
              <div className={`${styles.settingsField} ${styles.ttView}`}>
                <div className={styles.dd34} style={{ width: 260 }}>
                  <Dropdown
                    label="Who can view"
                    items={ttLevels}
                    value={settings.ttPrivacy}
                    placeholder={options.creator_info?.status === 'loading' ? 'Loading…' : 'Choose who can view'}
                    disabled={canLoad && !creator?.available}
                    error={failed(options.creator_info) ?? (creator && !creator.available ? (creator.reason ?? undefined) : undefined)}
                    onChange={(v) => onChange({ ttPrivacy: v as TikTokPrivacyLevel })}
                  />
                </div>
              </div>
              {TT_TOGGLES.map(([key, label, sub, flag]) => {
                const turnedOff = !!flag && creator?.interactions?.[flag as keyof typeof creator.interactions] === true;
                return (
                  <div key={key} className={styles.ttRow}>
                    <span>
                      {label}
                      <span>{turnedOff ? 'Turned off in your TikTok settings' : sub}</span>
                    </span>
                    <Toggle
                      aria-label={label}
                      checked={turnedOff ? false : (settings[key] as boolean)}
                      disabled={turnedOff}
                      onChange={(v) => onChange({ [key]: v })}
                    />
                  </div>
                );
              })}
            </div>
          )}
          {k === 'sc' && (
            <div className={styles.snapNote}>
              Snapchat only accepts posts to <b>Public Profiles</b>. Personal accounts will fail at
              publish time, and you won&apos;t be charged.
            </div>
          )}
          {k === 'ig' && (
            <div className={styles.settingsField}>
              <span className={styles.label}>Post type</span>
              <Segmented
                items={[...IG_TYPES]}
                value={settings.igType}
                onChange={(v) => onChange({ igType: v })}
                aria-label="Post type"
              />
              <span className={styles.settingsNote}>{IG_NOTE[settings.igType]}</span>
            </div>
          )}
        </div>
      )}
    </div>
  );
}
