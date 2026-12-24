import styles from '../composer.module.css';
import type { ComposerMedia, ComposerSettings } from '../types';

export interface PreviewAccount {
  initials: string;
  /** "@alexm" */
  handle: string;
  displayName: string;
  sub: string;
  /** A Company page rather than a person. */
  organization?: boolean;
}

export interface PreviewProps {
  text: string;
  media: ComposerMedia[];
  account: PreviewAccount;
  /** Scheduled moment; null/undefined = now. */
  date?: Date | null;
  settings?: ComposerSettings;
}

export const bare = (handle: string) => handle.replace(/^@/, '');

const SHORT = new Intl.DateTimeFormat('en-US', { month: 'short', day: 'numeric' });

/** "Sep 12" for a scheduled post, else the platform's "now" wording. */
export const when = (date: Date | null | undefined, now: string) =>
  date ? SHORT.format(date) : now;

const TOKEN = /(#[\p{L}\p{N}_]+|@[\p{L}\p{N}_.]+|https?:\/\/\S+|www\.\S+)/u;

/** Live text with hashtags, mentions and links in the platform's link colour. */
export function RichText({
  text,
  color,
  placeholder = 'Your post will appear here…',
}: {
  text: string;
  color: string;
  placeholder?: string;
}) {
  if (!text) return <span style={{ opacity: 0.45 }}>{placeholder}</span>;
  return (
    <>
      {text.split(TOKEN).map((part, i) =>
        i % 2 ? (
          <span key={i} style={{ color }}>
            {part}
          </span>
        ) : (
          part
        )
      )}
    </>
  );
}

/** How each network arranges several images in the feed. */
export type MediaLayout = 'facebook' | 'x' | 'linkedin';

interface Tile {
  /** Grid columns the tile spans. */
  span: number;
  /** CSS aspect ratio; undefined stretches to the row (X's tall first image). */
  ratio?: string;
  rowSpan?: number;
}

/**
 * Columns and tiles per layout and count, as the networks show them: Facebook and LinkedIn lead with one
 * large image, X keeps the whole frame 16:9 (one tall image beside two, or a 2×2 grid). Tiles past the
 * last shown one are summed into a "+N" on it.
 */
function arrange(layout: MediaLayout, n: number): { cols: number; tiles: Tile[] } {
  if (n === 1) return { cols: 1, tiles: [{ span: 1, ratio: '16 / 9' }] };
  if (layout === 'x') {
    if (n === 2) return { cols: 2, tiles: [{ span: 1, ratio: '8 / 9' }, { span: 1, ratio: '8 / 9' }] };
    if (n === 3)
      return { cols: 2, tiles: [{ span: 1, rowSpan: 2 }, { span: 1, ratio: '16 / 9' }, { span: 1, ratio: '16 / 9' }] };
    return { cols: 2, tiles: Array.from({ length: 4 }, () => ({ span: 1, ratio: '16 / 9' })) };
  }
  if (n === 2) return { cols: 2, tiles: [{ span: 1, ratio: '1 / 1' }, { span: 1, ratio: '1 / 1' }] };
  if (n === 3) return { cols: 2, tiles: [{ span: 2, ratio: '16 / 9' }, { span: 1, ratio: '1 / 1' }, { span: 1, ratio: '1 / 1' }] };
  if (layout === 'facebook' && n >= 5)
    return {
      cols: 6,
      tiles: [{ span: 3, ratio: '1 / 1' }, { span: 3, ratio: '1 / 1' }, ...Array.from({ length: 3 }, () => ({ span: 2, ratio: '1 / 1' }))],
    };
  return { cols: 3, tiles: [{ span: 3, ratio: '16 / 9' }, ...Array.from({ length: 3 }, () => ({ span: 1, ratio: '1 / 1' }))] };
}

/** Feed-style media grid in the network's own layout. `radius` rounds the outer frame. */
export function MediaGrid({
  media,
  layout = 'facebook',
  radius = 0,
  border,
}: {
  media: ComposerMedia[];
  layout?: MediaLayout;
  radius?: number;
  border?: string;
}) {
  if (!media.length) return null;
  const { cols, tiles } = arrange(layout, media.length);
  const hidden = media.length - tiles.length;
  return (
    <div
      className={styles.pvGrid}
      style={{ gridTemplateColumns: `repeat(${cols}, 1fr)`, borderRadius: radius, border }}
    >
      {tiles.map((t, i) => {
        const m = media[i];
        return (
          <div
            key={m.id}
            className={styles.pvTile}
            style={{
              gridColumn: `span ${t.span}`,
              gridRow: t.rowSpan ? `span ${t.rowSpan}` : undefined,
              aspectRatio: t.ratio,
              backgroundImage: `url(${m.url})`,
            }}
          >
            {m.video && m.duration && <span className={styles.pvDur}>{m.duration}</span>}
            {hidden > 0 && i === tiles.length - 1 && <span className={styles.pvMore}>+{hidden}</span>}
          </div>
        );
      })}
    </div>
  );
}

export const Dots = ({ size = 18, color = 'currentColor' }: { size?: number; color?: string }) => (
  <svg width={size} height={size} viewBox="0 0 24 24" fill={color} aria-hidden="true">
    <circle cx="12" cy="12" r="1.5" />
    <circle cx="6" cy="12" r="1.5" />
    <circle cx="18" cy="12" r="1.5" />
  </svg>
);

export const Globe = (
  <svg width="12" height="12" viewBox="0 0 16 16" fill="currentColor" aria-hidden="true">
    <path d="M8 1a7 7 0 107 7 7 7 0 00-7-7zm5.81 6H11.7A10.58 10.58 0 0010.66 3.13 6 6 0 0113.81 7zM8 13.83A9.23 9.23 0 016.32 9h3.36A9.23 9.23 0 018 13.83zM6.32 7A9.23 9.23 0 018 2.17 9.23 9.23 0 019.68 7zM5.34 3.13A10.58 10.58 0 004.3 7H2.19a6 6 0 013.15-3.87zM2.19 9H4.3a10.58 10.58 0 001.04 3.87A6 6 0 012.19 9zm8.47 3.87A10.58 10.58 0 0011.7 9h2.11a6 6 0 01-3.15 3.87z" />
  </svg>
);
