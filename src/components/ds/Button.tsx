import Link from 'next/link';
import type { ButtonHTMLAttributes, ReactNode } from 'react';

import styles from './ds.module.css';

type Variant = 'primary' | 'secondary' | 'ghost' | 'danger';
type Size = 'sm' | 'md' | 'lg';

interface Common {
  /** primary (filled blue) · secondary (white, hairline) · ghost (text) · danger (red outline) */
  variant?: Variant;
  /** sm 32px compact (tables) · md 36px default · lg 40px marketing */
  size?: Size;
  /** Square button holding only an icon. */
  iconOnly?: boolean;
  /** Shows a spinner before the label and blocks clicks. Danger fills red while loading. */
  loading?: boolean;
  className?: string;
  children: ReactNode;
}

type ButtonProps = Common & ButtonHTMLAttributes<HTMLButtonElement> & { href?: undefined };
type LinkProps = Common & { href: string; target?: string; rel?: string };

function cls(p: Common) {
  return [
    styles.btn,
    styles[p.variant ?? 'primary'],
    p.size && p.size !== 'md' ? styles[p.size] : '',
    p.iconOnly ? styles.iconOnly : '',
    p.loading ? styles.loading : '',
    p.className ?? '',
  ]
    .filter(Boolean)
    .join(' ');
}

/** Design-system button. Renders a Next `Link` when `href` is given. */
export default function Button(props: ButtonProps | LinkProps) {
  const { children, loading } = props;
  const content = (
    <>
      {loading && <span className={styles.spinner} aria-hidden="true" />}
      {children}
    </>
  );
  if ('href' in props && props.href) {
    const { href, target, rel } = props;
    return (
      <Link href={href} target={target} rel={rel} className={cls(props)} aria-disabled={loading || undefined}>
        {content}
      </Link>
    );
  }
  const {
    variant: _v,
    size: _s,
    iconOnly: _i,
    loading: _l,
    className: _c,
    children: _ch,
    href: _h,
    disabled,
    ...rest
  } = props as ButtonProps;
  return (
    <button type="button" {...rest} disabled={disabled || loading} aria-busy={loading || undefined} className={cls(props)}>
      {content}
    </button>
  );
}
