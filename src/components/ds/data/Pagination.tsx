'use client';

import styles from './data.module.css';

interface Props {
  page: number;
  pageCount: number;
  onPageChange: (page: number) => void;
}

function pageList(count: number, current: number) {
  if (count <= 7) return Array.from({ length: count }, (_, index) => index);
  const pages = new Set(
    [0, 1, 2, count - 1, current - 1, current, current + 1].filter(
      (page) => page >= 0 && page < count
    )
  );
  const result: (number | '…')[] = [];
  [...pages]
    .sort((a, b) => a - b)
    .forEach((page, index, sorted) => {
      if (index && page - sorted[index - 1] > 1) result.push('…');
      result.push(page);
    });
  return result;
}

export default function Pagination({ page, pageCount, onPageChange }: Props) {
  return (
    <nav className={styles.pages} aria-label="Pagination">
      <button
        type="button"
        className={styles.pageNav}
        aria-label="Previous page"
        disabled={page === 0}
        onClick={() => onPageChange(page - 1)}
      >
        ‹
      </button>
      {pageList(pageCount, page).map((item, index) =>
        item === '…' ? (
          <span key={`ellipsis-${index}`} className={styles.ellipsis}>
            …
          </span>
        ) : (
          <button
            key={item}
            type="button"
            className={styles.pageBtn}
            aria-label={`Page ${item + 1}`}
            aria-current={item === page ? 'page' : undefined}
            onClick={() => onPageChange(item)}
          >
            {item + 1}
          </button>
        )
      )}
      <button
        type="button"
        className={styles.pageNav}
        aria-label="Next page"
        disabled={page >= pageCount - 1}
        onClick={() => onPageChange(page + 1)}
      >
        ›
      </button>
    </nav>
  );
}
