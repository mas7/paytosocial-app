'use client';

import { useId, useRef, useState, type ReactNode } from 'react';

import styles from './overlays.module.css';

/** Dark 12px tooltip above the child, max 240 wide, arrow bottom-left, 300ms show delay, `fadeIn .12s`. */
export default function Tooltip({ content, children, delay = 300 }: { content: ReactNode; children: ReactNode; delay?: number }) {
  const [show, setShow] = useState(false);
  const timer = useRef<number>(undefined);
  const id = useId();

  const enter = () => {
    timer.current = window.setTimeout(() => setShow(true), delay);
  };
  const leave = () => {
    window.clearTimeout(timer.current);
    setShow(false);
  };

  return (
    <span
      className={styles.tipWrap}
      onMouseEnter={enter}
      onMouseLeave={leave}
      onFocus={enter}
      onBlur={leave}
      aria-describedby={show ? id : undefined}
    >
      {children}
      {show && (
        <span role="tooltip" id={id} className={styles.tip}>
          {content}
          <span className={styles.tipArrow} aria-hidden="true" />
        </span>
      )}
    </span>
  );
}
