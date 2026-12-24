import type { HTMLAttributes } from 'react';

import styles from './ds.module.css';

interface Props extends HTMLAttributes<HTMLDivElement> {
  /** Soft brand-50 fill (summaries, selected states). */
  soft?: boolean;
  /** Apply the default 20px padding. */
  padded?: boolean;
  /** Clickable card: hairline darkens and shadow lifts on hover. */
  hover?: boolean;
}

/** Design-system card: white, line-200 border, 8px radius, xs shadow. */
export default function Card({ soft, padded = true, hover, className, ...rest }: Props) {
  const cn = [
    styles.card,
    padded ? styles.cardPadded : '',
    soft ? styles.cardSoft : '',
    hover ? styles.cardHover : '',
    className ?? '',
  ]
    .filter(Boolean)
    .join(' ');
  return <div {...rest} className={cn} />;
}
