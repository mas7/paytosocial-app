'use client';

import { useEffect, useRef, useState } from 'react';
import type { DragEvent, ReactNode } from 'react';

import {
  PLATFORM_COLORS,
  PLATFORM_NAMES,
  type PlatformKey,
  platformLogo,
} from '@/components/sections/hero-plan/platforms';

import Button from '../Button';
import StatusChip from '../StatusChip';
import CalendarChip from './CalendarChip';
import PostCard from './PostCard';
import styles from './calendar.module.css';
import {
  type CalendarPost,
  type CalendarView,
  addDays,
  byTime,
  fmtDay,
  fmtWhen,
  sameDay,
  startOfWeek,
} from './types';

const DOW = ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'];
const HOURS = Array.from({ length: 14 }, (_, i) => `${String(i + 7).padStart(2, '0')}:00`);
const HOUR_PX = 56;
const MAX_CHIPS = 3;
const TOAST_MS = 4500;

const Plus = () => (
  <svg
    width="11"
    height="11"
    viewBox="0 0 16 16"
    fill="none"
    stroke="currentColor"
    strokeWidth="1.8"
    aria-hidden="true"
  >
    <path d="M8 3v10M3 8h10" />
  </svg>
);
const Chevron = ({ dir }: { dir: 'l' | 'r' }) => (
  <svg
    width="12"
    height="12"
    viewBox="0 0 16 16"
    fill="none"
    stroke="currentColor"
    strokeWidth="1.8"
    aria-hidden="true"
  >
    <path d={dir === 'l' ? 'M10 4L6 8l4 4' : 'M6 4l4 4-4 4'} />
  </svg>
);
const External = () => (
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
);

/** "N published · N scheduled" for a list of posts. */
function summary(list: CalendarPost[]) {
  const pub = list.filter((p) => p.status === 'published').length;
  const sch = list.filter((p) => p.status === 'scheduled').length;
  return `${pub} published · ${sch} scheduled`;
}

function DayNum({ d, today }: { d: Date; today: boolean }) {
  return <span className={`${styles.dayNum} ${today ? styles.dayToday : ''}`}>{d.getDate()}</span>;
}

interface Props {
  posts: CalendarPost[];
  /** Highlighted day; its time-of-day drives the week view's now-line. Defaults to `new Date()`. */
  today?: Date;
  /** Controlled view. Omit to keep it internal (`defaultView`). */
  view?: CalendarView;
  defaultView?: CalendarView;
  onViewChange?: (view: CalendarView) => void;
  /** A chip was dropped on another day (also fired by Undo with the original day). */
  onMove?: (id: CalendarPost['id'], newDate: Date) => void;
  /** "Edit" in the detail popover. */
  onOpen?: (id: CalendarPost['id']) => void;
  /** Empty day clicked / "New post" (date undefined). */
  onCreate?: (date?: Date) => void;
  onRetry?: (id: CalendarPost['id']) => void;
  /** Viewer may create / move posts. False renders read-only. */
  canPost?: boolean;
  /** Dashboard-home variant: 2 chips per cell, 92px rows, shorter week view. */
  compact?: boolean;
  /** Replaces the "New post" button in the toolbar (e.g. an "Open calendar" link). */
  toolbarAction?: ReactNode;
  /** Platform dots at the right of the legend that filter the visible posts. */
  platformFilter?: boolean;
  /** Chip clicked. When set, replaces the built-in detail popover. */
  onSelect?: (id: CalendarPost['id']) => void;
  /** "+N more" clicked. When set, replaces the built-in day popover. */
  onMore?: (day: Date) => void;
}

/** Month / week post calendar with drag-to-reschedule, detail + "+N more" popovers, undo toast. Collapses to a day agenda under 768px. */
export default function Calendar({
  posts,
  today: todayProp,
  view: viewProp,
  defaultView = 'month',
  onViewChange,
  onMove,
  onOpen,
  onCreate,
  onRetry,
  canPost = true,
  compact,
  toolbarAction,
  platformFilter,
  onSelect,
  onMore,
}: Props) {
  const maxChips = compact ? 2 : MAX_CHIPS;
  const [plat, setPlat] = useState<PlatformKey | null>(null);
  const shown = plat ? posts.filter((p) => p.platform === plat) : posts;
  const [todayState] = useState(() => todayProp ?? new Date());
  const today = todayProp ?? todayState;
  const [viewState, setViewState] = useState<CalendarView>(defaultView);
  const view = viewProp ?? viewState;
  const setView = (v: CalendarView) => {
    setViewState(v);
    onViewChange?.(v);
  };

  const [anchor, setAnchor] = useState(() => new Date(today.getFullYear(), today.getMonth(), 1));
  const [weekAnchor, setWeekAnchor] = useState(() => startOfWeek(today));
  const [dayAnchor, setDayAnchor] = useState(() => addDays(today, 0));
  const [drag, setDrag] = useState<CalendarPost['id'] | null>(null);
  const [over, setOver] = useState<number | null>(null);
  const [detail, setDetail] = useState<CalendarPost['id'] | null>(null);
  const [more, setMore] = useState<number | null>(null);
  const [toast, setToast] = useState<{ msg: string; undo: () => void } | null>(null);
  const [mobile, setMobile] = useState(false);
  const timer = useRef<ReturnType<typeof setTimeout> | undefined>(undefined);

  useEffect(() => {
    const mq = window.matchMedia('(max-width: 767px)');
    const sync = () => setMobile(mq.matches);
    sync();
    mq.addEventListener('change', sync);
    return () => mq.removeEventListener('change', sync);
  }, []);

  const close = () => {
    setDetail(null);
    setMore(null);
  };
  useEffect(() => {
    if (detail === null && more === null) return;
    const onKey = (e: KeyboardEvent) => e.key === 'Escape' && close();
    window.addEventListener('keydown', onKey);
    return () => window.removeEventListener('keydown', onKey);
  }, [detail, more]);

  const showToast = (msg: string, undo: () => void) => {
    clearTimeout(timer.current);
    setToast({ msg, undo });
    timer.current = setTimeout(() => setToast(null), TOAST_MS);
  };
  useEffect(() => () => clearTimeout(timer.current), []);

  const onDay = (d: Date) => shown.filter((p) => sameDay(p.date, d)).sort(byTime);
  const openChip = onSelect ?? setDetail;
  const openMore = (d: Date) => (onMore ? onMore(d) : setMore(+d));

  /* ---- navigation ---- */
  const mode: 'month' | 'week' | 'day' = mobile ? 'day' : view;
  const page = (n: number) => {
    if (mode === 'month') setAnchor((a) => new Date(a.getFullYear(), a.getMonth() + n, 1));
    else if (mode === 'week') setWeekAnchor((w) => addDays(w, 7 * n));
    else setDayAnchor((d) => addDays(d, n));
  };
  const goToday = () => {
    setAnchor(new Date(today.getFullYear(), today.getMonth(), 1));
    setWeekAnchor(startOfWeek(today));
    setDayAnchor(addDays(today, 0));
  };

  /* ---- month cells ---- */
  const gridStart = startOfWeek(anchor);
  const cells = Array.from({ length: 42 }, (_, i) => {
    const d = addDays(gridStart, i);
    return { d, inM: d.getMonth() === anchor.getMonth(), list: onDay(d) };
  });
  const rows = cells.slice(35).every((c) => !c.inM) ? cells.slice(0, 35) : cells;

  /* ---- week ---- */
  const weekDays = Array.from({ length: 7 }, (_, i) => addDays(weekAnchor, i));
  const nowTop = ((today.getHours() - 7) * 60 + today.getMinutes()) * (HOUR_PX / 60);

  const visible =
    mode === 'month'
      ? cells.filter((c) => c.inM).flatMap((c) => c.list)
      : mode === 'week'
        ? weekDays.flatMap(onDay)
        : onDay(dayAnchor);
  const title =
    mode === 'month'
      ? anchor.toLocaleDateString('en-US', { month: 'long', year: 'numeric' })
      : mode === 'week'
        ? `${fmtDay(weekAnchor)} – ${fmtDay(weekDays[6])}, ${weekDays[6].getFullYear()}`
        : dayAnchor.toLocaleDateString('en-US', {
            weekday: 'short',
            month: 'short',
            day: 'numeric',
          });

  /* ---- drag / drop ---- */
  const drop = (d: Date, inM: boolean) => (e: DragEvent) => {
    e.preventDefault();
    const p = posts.find((x) => x.id === drag);
    setDrag(null);
    setOver(null);
    if (!inM || !p || sameDay(p.date, d)) return;
    const from = p.date;
    onMove?.(p.id, d);
    showToast(`Moved to ${fmtDay(d)}`, () => onMove?.(p.id, from));
  };

  const detailPost = detail === null ? undefined : posts.find((p) => p.id === detail);
  const moreDay = more === null ? undefined : new Date(more);
  const moreList = moreDay ? onDay(moreDay) : [];

  return (
    <div className={styles.cal}>
      {/* toolbar */}
      <div className={styles.toolbar}>
        <div className={styles.nav}>
          <button
            type="button"
            className={styles.navBtn}
            onClick={() => page(-1)}
            aria-label={`Previous ${mode}`}
          >
            <Chevron dir="l" />
          </button>
          <button
            type="button"
            className={styles.navBtn}
            onClick={() => page(1)}
            aria-label={`Next ${mode}`}
          >
            <Chevron dir="r" />
          </button>
        </div>
        <button type="button" className={styles.todayBtn} onClick={goToday}>
          Today
        </button>
        <div className={styles.heading}>
          <div className={styles.title}>{title}</div>
          <div className={styles.summary}>{summary(visible)}</div>
        </div>
        <div className={styles.toolbarRight}>
          <div className={styles.seg} role="group" aria-label="View">
            {(['month', 'week'] as const).map((v) => (
              <button
                key={v}
                type="button"
                className={`${styles.segBtn} ${view === v ? styles.segOn : ''}`}
                aria-pressed={view === v}
                onClick={() => setView(v)}
              >
                {v === 'month' ? 'Month' : 'Week'}
              </button>
            ))}
          </div>
          {toolbarAction ??
            (canPost && (
              <Button size="sm" className={styles.newPost} onClick={() => onCreate?.()}>
                <Plus />
                New post
              </Button>
            ))}
        </div>
      </div>

      {/* legend */}
      <div className={styles.legend}>
        <span className={styles.legendLabel}>Legend</span>
        <span className={styles.legendItem}>
          <span className={`${styles.sw} ${styles.swPublished}`} />
          Published
        </span>
        <span className={styles.legendItem}>
          <span className={`${styles.sw} ${styles.swScheduled}`} />
          Scheduled
        </span>
        <span className={styles.legendItem}>
          <span className={`${styles.sw} ${styles.swDraft}`} />
          Draft
        </span>
        <span className={styles.legendItem}>
          <span className={`${styles.sw} ${styles.swFailed}`} />
          Failed
        </span>
        <span className={styles.legendItem}>
          <span className={`${styles.sw} ${styles.swPublishing}`} />
          Publishing
        </span>
        {platformFilter && (
          <span className={styles.filters} role="group" aria-label="Filter by platform">
            {(Object.keys(PLATFORM_NAMES) as PlatformKey[]).map((k) => (
              <button
                key={k}
                type="button"
                className={`${styles.filterDot} ${plat === k ? styles.filterOn : ''} ${plat && plat !== k ? styles.filterOff : ''}`}
                style={{ background: PLATFORM_COLORS[k] }}
                title={PLATFORM_NAMES[k]}
                aria-label={PLATFORM_NAMES[k]}
                aria-pressed={plat === k}
                onClick={() => setPlat(plat === k ? null : k)}
              >
                {platformLogo(k, undefined, 10)}
              </button>
            ))}
          </span>
        )}
        <span className={platformFilter ? styles.legendHintAfter : styles.legendHint}>
          {canPost ? 'Drag a chip to reschedule · click a day to schedule' : 'Read-only'}
        </span>
      </div>

      {/* month */}
      {mode === 'month' && (
        <>
          <div className={styles.dow}>
            {DOW.map((d) => (
              <div key={d}>{d}</div>
            ))}
          </div>
          <div className={`${styles.grid} ${compact ? styles.gridCompact : ''}`}>
            {rows.map(({ d, inM, list }) => {
              const isToday = sameDay(d, today);
              const empty = inM && list.length === 0 && canPost;
              const cn = [
                styles.cell,
                inM ? '' : styles.cellOther,
                isToday ? styles.cellToday : '',
                over === +d ? styles.cellOver : '',
                empty ? styles.cellEmpty : '',
              ]
                .filter(Boolean)
                .join(' ');
              return (
                <div
                  key={+d}
                  className={cn}
                  onClick={empty ? () => onCreate?.(d) : undefined}
                  onDragOver={(e) => {
                    if (!inM || drag === null) return;
                    e.preventDefault();
                    if (over !== +d) setOver(+d);
                  }}
                  onDragLeave={(e) => {
                    if (over === +d && !e.currentTarget.contains(e.relatedTarget as Node))
                      setOver(null);
                  }}
                  onDrop={drop(d, inM)}
                >
                  <div className={styles.cellHead}>
                    <DayNum d={d} today={isToday} />
                  </div>
                  {inM &&
                    list.slice(0, maxChips).map((p) => (
                      <CalendarChip
                        key={p.id}
                        post={p}
                        draggable={canPost && (p.status === 'scheduled' || p.status === 'draft')}
                        dragging={drag === p.id}
                        onClick={openChip}
                        onDragStart={setDrag}
                        onDragEnd={() => {
                          setDrag(null);
                          setOver(null);
                        }}
                      />
                    ))}
                  {inM && list.length > maxChips && (
                    <button
                      type="button"
                      className={styles.moreBtn}
                      onClick={(e) => {
                        e.stopPropagation();
                        openMore(d);
                      }}
                    >
                      +{list.length - maxChips} more
                    </button>
                  )}
                  {empty && (
                    <div className={styles.schedHere}>
                      <span>
                        <Plus />
                        Schedule here
                      </span>
                    </div>
                  )}
                </div>
              );
            })}
          </div>
        </>
      )}

      {/* week */}
      {mode === 'week' && (
        <>
          <div className={styles.weekHead}>
            <div />
            {weekDays.map((d) => {
              return (
                <div key={+d} className={styles.weekDay}>
                  <span className={styles.weekDow}>{DOW[(d.getDay() + 6) % 7]}</span>
                  <DayNum d={d} today={sameDay(d, today)} />
                </div>
              );
            })}
          </div>
          <div className={`${styles.weekScroll} ${compact ? styles.weekScrollCompact : ''}`}>
            <div className={styles.weekBody}>
              <div className={styles.hours}>
                {HOURS.map((h) => (
                  <div key={h} className={styles.hour}>
                    {h}
                  </div>
                ))}
              </div>
              {weekDays.map((d) => {
                const isToday = sameDay(d, today);
                return (
                  <div
                    key={+d}
                    className={`${styles.weekCol} ${isToday ? styles.weekColToday : ''}`}
                  >
                    {HOURS.map((h) => (
                      <div key={h} className={styles.slot} />
                    ))}
                    {onDay(d).map((p) => {
                      const [hh, mm] = p.time.split(':').map(Number);
                      return (
                        <CalendarChip
                          key={p.id}
                          post={p}
                          variant="week"
                          top={((hh - 7) * 60 + mm) * (HOUR_PX / 60) + 2}
                          onClick={openChip}
                        />
                      );
                    })}
                    {isToday && nowTop >= 0 && nowTop <= HOURS.length * HOUR_PX && (
                      <div className={styles.nowLine} style={{ top: nowTop }}>
                        <span />
                      </div>
                    )}
                  </div>
                );
              })}
            </div>
          </div>
        </>
      )}

      {/* day agenda (mobile) */}
      {mode === 'day' && (
        <div className={styles.agenda}>
          {visible.length === 0 ? (
            <div className={styles.agendaEmpty}>
              Nothing scheduled.{' '}
              {canPost && (
                <a href="#" onClick={(e) => (e.preventDefault(), onCreate?.(dayAnchor))}>
                  Schedule here
                </a>
              )}
            </div>
          ) : (
            visible.map((p) => <PostCard key={p.id} post={p} compact onClick={openChip} />)
          )}
        </div>
      )}

      {/* detail popover */}
      {detailPost && (
        <>
          <div className={styles.backdrop} onClick={close} />
          <div
            className={`${styles.pop} ${styles.detail}`}
            role="dialog"
            aria-label={detailPost.title}
          >
            {detailPost.imageUrl && (
              <div
                className={styles.detailImg}
                style={{ backgroundImage: `url(${detailPost.imageUrl})` }}
              />
            )}
            <div className={styles.detailBody}>
              <div className={styles.detailHead}>
                <span
                  className={styles.avatar}
                  style={{ background: PLATFORM_COLORS[detailPost.platform] }}
                  aria-label={PLATFORM_NAMES[detailPost.platform]}
                >
                  {platformLogo(detailPost.platform, undefined, 14)}
                </span>
                <div className={styles.detailWho}>
                  <div className={styles.detailAccount}>{detailPost.account}</div>
                  <div className={styles.detailWhen}>{fmtWhen(detailPost)}</div>
                </div>
                <StatusChip status={detailPost.status} />
              </div>
              <div className={styles.body}>{detailPost.body ?? detailPost.title}</div>
              {detailPost.status === 'failed' && detailPost.error && (
                <div className={styles.errorBox}>
                  {detailPost.error}
                </div>
              )}
              <div className={styles.actions}>
                {detailPost.status === 'failed' && canPost && (
                  <Button size="sm" className={styles.act} onClick={() => onRetry?.(detailPost.id)}>
                    Retry
                  </Button>
                )}
                {detailPost.status === 'published' && (
                  <Button
                    size="sm"
                    variant="secondary"
                    className={styles.act}
                    href={detailPost.url ?? '#'}
                    target="_blank"
                    rel="noreferrer"
                  >
                    View on {PLATFORM_NAMES[detailPost.platform]}
                    <External />
                  </Button>
                )}
                {detailPost.status !== 'published' &&
                  detailPost.status !== 'publishing' &&
                  canPost && (
                    <Button
                      size="sm"
                      variant="secondary"
                      className={styles.act}
                      onClick={() => onOpen?.(detailPost.id)}
                    >
                      Edit
                    </Button>
                  )}
                <Button size="sm" variant="ghost" className={styles.actClose} onClick={close}>
                  Close
                </Button>
              </div>
            </div>
          </div>
        </>
      )}

      {/* "+N more" popover */}
      {moreDay && (
        <>
          <div className={styles.backdrop} onClick={close} />
          <div
            className={`${styles.pop} ${styles.more}`}
            role="dialog"
            aria-label={fmtDay(moreDay)}
          >
            <div className={styles.moreHead}>
              <span className={styles.moreTitle}>
                {moreDay.toLocaleDateString('en-US', {
                  weekday: 'short',
                  month: 'short',
                  day: 'numeric',
                })}
              </span>
              <span className={styles.moreSummary}>
                {moreList.length} posts
              </span>
            </div>
            <div className={styles.moreList}>
              {moreList.map((p) => (
                <CalendarChip
                  key={p.id}
                  post={p}
                  variant="row"
                  onClick={(id) => {
                    setMore(null);
                    setDetail(id);
                  }}
                />
              ))}
            </div>
          </div>
        </>
      )}

      {/* undo toast */}
      {toast && (
        <div className={styles.toast} role="status">
          {toast.msg}
          <button
            type="button"
            className={styles.undoBtn}
            onClick={() => {
              toast.undo();
              clearTimeout(timer.current);
              setToast(null);
            }}
          >
            Undo
          </button>
        </div>
      )}
    </div>
  );
}
