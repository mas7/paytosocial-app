'use client';

import { type ReactNode, useEffect, useMemo, useState } from 'react';

import MiniSelect from './MiniSelect';
import Pagination from './Pagination';
import styles from './data.module.css';

export interface Column<T> {
  key: string;
  label: string;
  /** Grid track, default `1fr`. */
  width?: string;
  align?: 'left' | 'right';
  /** Present → header is sortable by this value. */
  sortValue?: (row: T) => string | number;
  /** Listed in the Columns menu. */
  optional?: boolean;
  defaultHidden?: boolean;
  /** On phones rows become cards: `primary` takes the first full line, `hide` is left out. */
  mobile?: 'primary' | 'hide';
  render: (row: T) => ReactNode;
}

export interface RowMenuItem {
  label: string;
  onSelect?: () => void;
  tone?: 'brand' | 'danger';
  /** Mono hint at the right, e.g. "R". */
  shortcut?: string;
}

export interface BulkAction {
  label: string;
  onClick: (keys: string[]) => void;
  tone?: 'danger';
}

export type Density = 'comfortable' | 'compact';

interface Props<T> {
  columns: Column<T>[];
  /** Already filtered by the caller (search/filters live in `toolbar`). */
  rows: T[];
  rowKey: (row: T) => string;
  selectable?: boolean;
  /** Render prop for the expanded row; the chevron appears when set. */
  expand?: (row: T) => ReactNode;
  /** Contextual kebab items per row; `'divider'` draws a hairline. */
  menu?: (row: T) => (RowMenuItem | 'divider')[];
  /** Left side of the toolbar (search, filters). */
  toolbar?: ReactNode;
  onExport?: () => void;
  bulkActions?: BulkAction[];
  /** Unfiltered total for the footer count. */
  total?: number;
  itemLabel?: string;
  pageSize?: number;
  pageSizes?: number[];
  initialSort?: { key: string; dir: 'asc' | 'desc' };
  initialDensity?: Density;
  emptyTitle?: string;
  emptyBody?: ReactNode;
}

const Check = () => (
  <svg
    width="10"
    height="10"
    viewBox="0 0 10 10"
    fill="none"
    stroke="#fff"
    strokeWidth="1.8"
    aria-hidden="true"
  >
    <path d="M2 5l2.2 2.2L8 3" />
  </svg>
);
const Minus = () => (
  <svg
    width="10"
    height="10"
    viewBox="0 0 10 10"
    fill="none"
    stroke="#fff"
    strokeWidth="1.8"
    aria-hidden="true"
  >
    <path d="M2 5h6" />
  </svg>
);

/** Generic data table: sort, tri-state selection + bulk bar, expandable rows, contextual kebab, density, columns, pagination. */
export default function DataTable<T>({
  columns,
  rows,
  rowKey,
  selectable,
  expand,
  menu,
  toolbar,
  onExport,
  bulkActions = [],
  total,
  itemLabel = 'rows',
  pageSize: initialPageSize = 10,
  pageSizes = [10, 25, 50],
  initialSort,
  initialDensity = 'comfortable',
  emptyTitle = 'Nothing here',
  emptyBody,
}: Props<T>) {
  const [sort, setSort] = useState(initialSort);
  const [selected, setSelected] = useState<Set<string>>(() => new Set());
  const [expanded, setExpanded] = useState<Set<string>>(() => new Set());
  const [openMenu, setOpenMenu] = useState<string | null>(null);
  const [density, setDensity] = useState<Density>(initialDensity);
  const [hidden, setHidden] = useState<Set<string>>(
    () => new Set(columns.filter((c) => c.defaultHidden).map((c) => c.key))
  );
  const [pageSize, setPageSize] = useState(initialPageSize);
  const [pageRaw, setPage] = useState(0);

  useEffect(() => {
    if (openMenu === null) return;
    const close = (e: MouseEvent) => {
      if (!(e.target as Element).closest(`.${styles.kebabWrap}`)) setOpenMenu(null);
    };
    const esc = (e: KeyboardEvent) => e.key === 'Escape' && setOpenMenu(null);
    document.addEventListener('mousedown', close);
    document.addEventListener('keydown', esc);
    return () => {
      document.removeEventListener('mousedown', close);
      document.removeEventListener('keydown', esc);
    };
  }, [openMenu]);

  const sorted = useMemo(() => {
    const col = sort && columns.find((c) => c.key === sort.key);
    if (!sort || !col?.sortValue) return rows;
    const sv = col.sortValue;
    const dir = sort.dir === 'asc' ? 1 : -1;
    return [...rows].sort((a, b) => {
      const x = sv(a);
      const y = sv(b);
      return (
        (typeof x === 'string' && typeof y === 'string'
          ? x.localeCompare(y)
          : x < y
            ? -1
            : x > y
              ? 1
              : 0) * dir
      );
    });
  }, [rows, sort, columns]);

  const pageCount = Math.max(1, Math.ceil(sorted.length / pageSize));
  const page = Math.min(pageRaw, pageCount - 1);
  const pageRows = sorted.slice(page * pageSize, (page + 1) * pageSize);
  const pageKeys = pageRows.map(rowKey);
  const onPage = pageKeys.filter((k) => selected.has(k)).length;
  const allOn = onPage > 0 && onPage === pageKeys.length;
  const someOn = onPage > 0 && !allOn;

  const visible = columns.filter((c) => !hidden.has(c.key));
  const optional = columns.filter((c) => c.optional);
  const dir = sort?.dir;
  const cols = [
    selectable && '16px',
    expand && '22px',
    ...visible.map((c) => c.width ?? '1fr'),
    menu && '28px',
  ]
    .filter(Boolean)
    .join(' ');

  const toggle = (set: Set<string>, k: string) => {
    const next = new Set(set);
    if (next.has(k)) next.delete(k);
    else next.add(k);
    return next;
  };
  const toggleAll = () =>
    setSelected((s) => {
      const next = new Set(s);
      pageKeys.forEach((k) => (allOn ? next.delete(k) : next.add(k)));
      return next;
    });
  const clickSort = (key: string) =>
    setSort((s) => ({ key, dir: s?.key === key && s.dir === 'asc' ? 'desc' : 'asc' }));

  return (
    <div className={`${styles.table} ${density === 'compact' ? styles.compact : ''}`}>
      <div className={styles.toolbar}>
        {toolbar}
        <div className={styles.toolbarRight}>
          <div className={styles.density} role="group" aria-label="Density">
            <button
              type="button"
              title="Comfortable"
              aria-pressed={density === 'comfortable'}
              onClick={() => setDensity('comfortable')}
            >
              <svg
                width="14"
                height="14"
                viewBox="0 0 16 16"
                fill="none"
                stroke="currentColor"
                strokeWidth="1.6"
                aria-hidden="true"
              >
                <path d="M2 4h12M2 8h12M2 12h12" />
              </svg>
            </button>
            <button
              type="button"
              title="Compact"
              aria-pressed={density === 'compact'}
              onClick={() => setDensity('compact')}
            >
              <svg
                width="14"
                height="14"
                viewBox="0 0 16 16"
                fill="none"
                stroke="currentColor"
                strokeWidth="1.6"
                aria-hidden="true"
              >
                <path d="M2 3h12M2 5.5h12M2 8h12M2 10.5h12M2 13h12" />
              </svg>
            </button>
          </div>
          {optional.length > 0 && (
            <span className={styles.columnsPick}>
              <MiniSelect
                multi
                label="Columns"
                display="Columns"
                width={130}
                options={optional.map((c) => ({ value: c.key, label: c.label }))}
                value={optional.filter((c) => !hidden.has(c.key)).map((c) => c.key)}
                onChange={(v) =>
                  setHidden(new Set(optional.filter((c) => !v.includes(c.key)).map((c) => c.key)))
                }
              />
            </span>
          )}
          {onExport && (
            <button type="button" className={styles.export} onClick={onExport}>
              <svg
                width="14"
                height="14"
                viewBox="0 0 16 16"
                fill="none"
                stroke="currentColor"
                strokeWidth="1.6"
                aria-hidden="true"
              >
                <path d="M8 2v8M4.5 6.5L8 10l3.5-3.5M3 13h10" />
              </svg>
              Export
            </button>
          )}
        </div>
      </div>

      {selectable && selected.size > 0 && (
        <div className={styles.bulk}>
          <span className={styles.bulkCount}>{selected.size} selected</span>
          <span className={styles.bulkDivider} aria-hidden="true" />
          {bulkActions.map((a) => (
            <button
              key={a.label}
              type="button"
              className={`${styles.bulkBtn} ${a.tone === 'danger' ? styles.bulkDanger : ''}`}
              onClick={() => a.onClick([...selected])}
            >
              {a.label}
            </button>
          ))}
          <a
            href="#"
            className={styles.bulkClear}
            onClick={(e) => (e.preventDefault(), setSelected(new Set()))}
          >
            Clear selection
          </a>
        </div>
      )}

      <div className={styles.scroll}>
        <div className={styles.head} style={{ ['--cols' as string]: cols }} role="row">
          {selectable && (
            <button
              type="button"
              className={`${styles.cb} ${allOn || someOn ? styles.cbOn : ''}`}
              aria-label="Select all on this page"
              aria-checked={someOn ? 'mixed' : allOn}
              role="checkbox"
              onClick={toggleAll}
            >
              {allOn ? <Check /> : someOn ? <Minus /> : null}
            </button>
          )}
          {expand && <span />}
          {visible.map((c) => {
            const sortable = !!c.sortValue;
            const on = sort?.key === c.key;
            return (
              <span
                key={c.key}
                role="columnheader"
                className={`${styles.thCell} ${c.align === 'right' ? styles.thRight : ''}`}
                aria-sort={on ? (dir === 'asc' ? 'ascending' : 'descending') : undefined}
              >
                <button
                  type="button"
                  className={styles.th}
                  data-sortable={sortable}
                  data-sorted={on}
                  disabled={!sortable}
                  onClick={() => sortable && clickSort(c.key)}
                >
                  {c.label}
                  {sortable && (
                    <span className={styles.arrow}>{on && dir === 'desc' ? '▼' : '▲'}</span>
                  )}
                </button>
              </span>
            );
          })}
          {menu && <span />}
        </div>

        {pageRows.map((row) => {
          const k = rowKey(row);
          const isOn = selected.has(k);
          const isOpen = expanded.has(k);
          return (
            <div key={k} className={styles.rowWrap} data-selected={isOn}>
              <div className={styles.row} style={{ ['--cols' as string]: cols }} role="row">
                {selectable && (
                  <button
                    type="button"
                    role="checkbox"
                    aria-checked={isOn}
                    aria-label="Select row"
                    className={`${styles.cb} ${isOn ? styles.cbOn : ''}`}
                    onClick={() => setSelected((s) => toggle(s, k))}
                  >
                    {isOn && <Check />}
                  </button>
                )}
                {expand && (
                  <button
                    type="button"
                    className={styles.chev}
                    aria-expanded={isOpen}
                    aria-label="Expand row"
                    onClick={() => setExpanded((s) => toggle(s, k))}
                  >
                    <svg
                      width="12"
                      height="12"
                      viewBox="0 0 16 16"
                      fill="none"
                      stroke="currentColor"
                      strokeWidth="1.8"
                      aria-hidden="true"
                    >
                      <path d="M6 4l4 4-4 4" />
                    </svg>
                  </button>
                )}
                {visible.map((c) => (
                  <span
                    key={c.key}
                    className={c.align === 'right' ? styles.right : undefined}
                    style={{ minWidth: 0 }}
                    data-mobile={c.mobile}
                  >
                    {c.render(row)}
                  </span>
                ))}
                {menu && (
                  <span className={styles.kebabWrap}>
                    <button
                      type="button"
                      className={styles.kebab}
                      aria-label="Row actions"
                      aria-haspopup="menu"
                      aria-expanded={openMenu === k}
                      onClick={() => setOpenMenu((m) => (m === k ? null : k))}
                    >
                      <svg
                        width="14"
                        height="14"
                        viewBox="0 0 16 16"
                        fill="currentColor"
                        aria-hidden="true"
                      >
                        <circle cx="3" cy="8" r="1.4" />
                        <circle cx="8" cy="8" r="1.4" />
                        <circle cx="13" cy="8" r="1.4" />
                      </svg>
                    </button>
                    {openMenu === k && (
                      <div className={styles.menu} role="menu">
                        {menu(row).map((item, i) =>
                          item === 'divider' ? (
                            <div key={i} className={styles.menuDivider} role="separator" />
                          ) : (
                            <button
                              key={item.label}
                              type="button"
                              role="menuitem"
                              className={`${styles.menuItem} ${item.tone === 'brand' ? styles.menuBrand : ''} ${item.tone === 'danger' ? styles.menuDanger : ''}`}
                              onClick={() => (setOpenMenu(null), item.onSelect?.())}
                            >
                              <span>{item.label}</span>
                              {item.shortcut && (
                                <span className={styles.menuKey}>{item.shortcut}</span>
                              )}
                            </button>
                          )
                        )}
                      </div>
                    )}
                  </span>
                )}
              </div>
              {expand && isOpen && <div className={styles.expanded}>{expand(row)}</div>}
            </div>
          );
        })}

        {sorted.length === 0 && (
          <div className={styles.tableEmpty}>
            <b>{emptyTitle}</b>
            {emptyBody && <span>{emptyBody}</span>}
          </div>
        )}
      </div>

      <div className={styles.foot}>
        <span>
          <span className={styles.mono}>{sorted.length}</span> of{' '}
          <span className={styles.mono}>{total ?? rows.length}</span> {itemLabel}
        </span>
        <Pagination
          page={page}
          pageCount={pageCount}
          onPageChange={(next) => {
            setPage(next);
            setSelected(new Set());
          }}
        />
        <MiniSelect
          label="Rows per page"
          size="sm"
          up
          width={120}
          options={pageSizes.map((n) => ({ value: String(n), label: `${n} / page` }))}
          value={String(pageSize)}
          onChange={(v) => {
            setPageSize(Number(v));
            setPage(0);
            setSelected(new Set());
          }}
        />
      </div>
    </div>
  );
}
