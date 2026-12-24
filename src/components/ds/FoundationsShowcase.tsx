'use client';

import { useState } from 'react';

import Button from './Button';
import Card from './Card';
import styles from './showcase.module.css';

const SWATCH = [
  ['brand-600', '#1D4ED8', 'Primary actions, links, selection, focus ring'],
  ['brand-700', '#1E40AF', 'Hover / pressed'],
  ['brand-50', '#EFF4FF', 'Selected rows, soft badges'],
] as const;
const INK = [
  ['ink-900', '#0F172A'],
  ['ink-700', '#334155'],
  ['ink-600', '#475569'],
  ['ink-500', '#64748B'],
  ['ink-400', '#94A3B8'],
  ['line-200', '#E2E8F0'],
  ['surface-100', '#F1F5F9'],
  ['canvas-50', '#F8FAFC'],
] as const;
const SEMANTIC = [
  ['Success', '#15803D', '#DCFCE7'],
  ['Warning', '#B45309', '#FEF3C7'],
  ['Danger', '#DC2626', '#FEE2E2'],
  ['Info / AI', '#6D28D9', '#EDE9FE'],
] as const;
const TYPE = [
  ['display-xl', '56 / 1.05 / -0.03em / 600', 'ds-display-xl', '$49 a month.'],
  ['display-lg', '40 / 1.1 / -0.025em / 600', 'ds-display-lg', 'Everything unlimited.'],
  ['heading-lg', '28 / 1.2 / -0.02em / 600', 'ds-heading-lg', 'Page title'],
  ['heading-md', '20 / 1.3 / -0.015em / 600', 'ds-heading-md', 'Section heading'],
  ['heading-sm', '16 / 1.4 / -0.01em / 600', 'ds-heading-sm', 'Card title'],
  [
    'body-lg',
    '17 / 1.6 / 400',
    'ds-body-lg',
    'Connect every account, invite the whole team, and post as often as you like. Try it free for 30 days, no card required.',
  ],
  [
    'body-md',
    '14 / 1.55 / 400',
    'ds-body-md',
    'Default UI text. Labels use 500 weight, helper text drops to ink-500.',
  ],
  ['caption', '12 / 1.5 / 400', 'ds-caption', 'Helper text, timestamps, table meta.'],
] as const;
const SPACE = [
  [1, 4],
  [2, 8],
  [3, 12],
  [4, 16],
  [6, 24],
  [8, 32],
  [12, 48],
  [16, 64],
] as const;

export function SectionHeader({
  eyebrow = 'COMPONENTS',
  title,
  blurb,
}: {
  eyebrow?: string;
  title: string;
  blurb?: string;
}) {
  return (
    <div>
      <div className={styles.eyebrow}>{eyebrow}</div>
      <h2 className={styles.h2}>{title}</h2>
      {blurb && <p className={styles.blurb}>{blurb}</p>}
    </div>
  );
}

export default function FoundationsShowcase() {
  const [loading, setLoading] = useState(false);

  return (
    <>
      <header className={styles.intro}>
        <div className={styles.introEyebrow}>01 · DESIGN SYSTEM</div>
        <h1 className={styles.h1}>A quieter system for a product that costs $49 a month.</h1>
        <p className={styles.introBlurb}>
          Clean slate. One blue, calm neutrals, mono for every number. Light only, 8px radii, 1px
          hairlines, shadows you barely notice. Built to feel like a payments company, not a poster.
        </p>
        <div className={styles.pills}>
          <span className={styles.pill}>General Sans · display &amp; body</span>
          <span className={`${styles.pill} ${styles.mono}`}>Commit Mono · numbers, code</span>
          <span className={styles.pill}>Airy density · 8px base</span>
        </div>
      </header>

      {/* COLOUR */}
      <section id="colour" className={styles.section}>
        <SectionHeader eyebrow="FOUNDATIONS" title="Colour" />
        <div className={styles.grid4}>
          {SWATCH.map(([name, hex, use], i) => (
            <div
              key={name}
              className={styles.swatch}
              style={i === 0 ? { gridColumn: 'span 2' } : undefined}
            >
              <div
                className={styles.swatchBlock}
                style={{
                  background: hex,
                  border: hex === '#EFF4FF' ? '1px solid #DBE4FF' : undefined,
                }}
              />
              <div className={styles.swatchRow}>
                <span style={{ fontWeight: 500 }}>{name}</span>
                <span className={`${styles.mono} ${styles.muted}`}>{hex}</span>
              </div>
              <div className={styles.caption}>{use}</div>
            </div>
          ))}
        </div>
        <div className={styles.grid8}>
          {INK.map(([name, hex]) => (
            <div key={name} className={styles.swatch}>
              <div
                className={styles.swatchSmall}
                style={{
                  background: hex,
                  border: hex === '#F8FAFC' ? '1px solid #E2E8F0' : undefined,
                }}
              />
              <div style={{ fontSize: 12, fontWeight: 500 }}>{name}</div>
              <div className={`${styles.mono} ${styles.caption}`} style={{ fontSize: 11 }}>
                {hex}
              </div>
            </div>
          ))}
        </div>
        <div className={styles.grid4}>
          {SEMANTIC.map(([name, solid, soft]) => (
            <div key={name} className={styles.semantic}>
              <div className={styles.semBlock} style={{ background: solid }} />
              <div className={styles.semBlock} style={{ background: soft }} />
              <div style={{ fontSize: 12, lineHeight: 1.5 }}>
                <b style={{ fontWeight: 600 }}>{name}</b>
                <br />
                <span className={`${styles.mono} ${styles.muted}`}>
                  {solid} / {soft}
                </span>
              </div>
            </div>
          ))}
        </div>
      </section>

      {/* TYPE */}
      <section id="type" className={styles.section}>
        <SectionHeader eyebrow="FOUNDATIONS" title="Typography" />
        <div className={styles.typeCard}>
          {TYPE.map(([name, spec, cls, sample]) => (
            <div key={name} className={styles.typeRow}>
              <div className={styles.typeMeta}>
                {name}
                <br />
                <span className={styles.mono}>{spec}</span>
              </div>
              <div
                className={cls}
                style={
                  cls.includes('body')
                    ? { color: cls === 'ds-body-lg' ? '#475569' : '#334155' }
                    : undefined
                }
              >
                {sample}
              </div>
            </div>
          ))}
          <div className={styles.typeRow}>
            <div className={styles.typeMeta}>
              mono-num
              <br />
              <span className={styles.mono}>tabular · all prices &amp; counts</span>
            </div>
            <div
              className="ds-mono-num"
              style={{ fontSize: 32, display: 'flex', gap: 32, alignItems: 'baseline' }}
            >
              <span>$49.00</span>
              <span style={{ fontSize: 20 }}>212 posts</span>
              <span style={{ fontSize: 14, color: '#64748B' }}>17 published · 12 trial days left</span>
            </div>
          </div>
          <div className={`${styles.typeRow} ${styles.typeRowLast}`}>
            <div className={styles.typeMeta}>
              mono-code
              <br />
              <span className={styles.mono}>13 / 1.6 · keys, endpoints</span>
            </div>
            <div className={`ds-mono-code ${styles.codeInline}`}>
              ptsl_live_9f3a…c21e &nbsp;·&nbsp; POST /api/v1/posts
            </div>
          </div>
        </div>
      </section>

      {/* SPACING */}
      <section id="space" className={styles.section}>
        <SectionHeader eyebrow="FOUNDATIONS" title="Spacing, radius, shadow" />
        <div className={styles.grid3}>
          <Card padded={false} className={styles.panel12}>
            <div className={styles.panelTitle}>Spacing · 4px base</div>
            {SPACE.map(([n, px]) => (
              <div key={n} className={styles.spaceRow}>
                <div className={styles.spaceBar} style={{ width: px }} />
                <span className={`${styles.mono} ${styles.caption}`}>
                  {n} · {px}px
                </span>
              </div>
            ))}
          </Card>
          <Card padded={false} className={styles.panel12}>
            <div className={styles.panelTitle}>Radius</div>
            <div style={{ display: 'flex', gap: 12, alignItems: 'flex-end' }}>
              {[
                ['sm 4', 4, false],
                ['md 6', 6, false],
                ['lg 8 ★', 8, true],
                ['xl 12', 12, false],
              ].map(([label, r, star]) => (
                <div key={String(label)} style={{ textAlign: 'center' }}>
                  <div
                    className={styles.radiusBox}
                    style={{
                      borderRadius: Number(r),
                      ...(star ? { border: '1px solid #1D4ED8', background: '#EFF4FF' } : {}),
                    }}
                  />
                  <div
                    className={`${styles.mono} ${styles.caption}`}
                    style={{ marginTop: 6, color: star ? '#1D4ED8' : undefined, fontSize: 11 }}
                  >
                    {label}
                  </div>
                </div>
              ))}
            </div>
            <div className={styles.caption}>
              Controls 6 · cards 8 · panels &amp; modals 12 · avatars round.
            </div>
          </Card>
          <Card padded={false} className={styles.panel12}>
            <div className={styles.panelTitle}>Shadow</div>
            <div style={{ display: 'flex', gap: 16 }}>
              {[
                ['xs · card', 'var(--shadow-xs)'],
                ['md · popover', 'var(--shadow-md)'],
                ['lg · modal', 'var(--shadow-lg)'],
              ].map(([label, sh]) => (
                <div key={label} style={{ textAlign: 'center' }}>
                  <div className={styles.shadowBox} style={{ boxShadow: sh }} />
                  <div
                    className={`${styles.mono} ${styles.caption}`}
                    style={{ marginTop: 6, fontSize: 11 }}
                  >
                    {label}
                  </div>
                </div>
              ))}
            </div>
            <div className={styles.caption}>
              Focus ring: <span className={styles.mono}>0 0 0 3px #BFDBFE</span> on brand border.
            </div>
          </Card>
        </div>
      </section>

      {/* GRID */}
      <section id="grid" className={styles.section}>
        <SectionHeader eyebrow="FOUNDATIONS" title="Grid" />
        <div className={styles.grid21}>
          <Card padded={false} className={styles.panel12}>
            <div className={styles.between}>
              <span style={{ fontWeight: 600 }}>Desktop 1440</span>
              <span className={`${styles.mono} ${styles.muted}`}>
                12 col · 24 gutter · 1200 max · 240 sidebar
              </span>
            </div>
            <div className={styles.gridDemo} style={{ gridTemplateColumns: 'repeat(12,1fr)' }}>
              {Array.from({ length: 12 }, (_, i) => (
                <div key={i} className={styles.gridCol} />
              ))}
            </div>
          </Card>
          <Card padded={false} className={styles.panel12}>
            <div className={styles.between}>
              <span style={{ fontWeight: 600 }}>Mobile 390</span>
              <span className={`${styles.mono} ${styles.muted}`}>
                4 col · 16 gutter · 20 margin
              </span>
            </div>
            <div
              className={styles.gridDemo}
              style={{ gridTemplateColumns: 'repeat(4,1fr)', maxWidth: 180 }}
            >
              {Array.from({ length: 4 }, (_, i) => (
                <div key={i} className={styles.gridCol} />
              ))}
            </div>
          </Card>
        </div>
      </section>

      {/* BUTTONS */}
      <section id="buttons" className={styles.section}>
        <SectionHeader
          title="Buttons"
          blurb="Hover and press them. 36px default, 40px on marketing, 32px compact in tables."
        />
        <Card padded={false} className={styles.panel12} style={{ padding: 32, gap: 28 }}>
          <div className={styles.btnGrid + ' ' + styles.caption}>
            <div />
            <div>Default</div>
            <div>Hover</div>
            <div>Focus</div>
            <div>Loading</div>
            <div>Disabled</div>
          </div>
          {(['primary', 'secondary', 'ghost', 'danger'] as const).map((v) => {
            const label = {
              primary: 'New post',
              secondary: 'Save draft',
              ghost: 'Cancel',
              danger: 'Delete post',
            }[v];
            const busy = {
              primary: 'Publishing',
              secondary: 'Saving',
              ghost: 'Working',
              danger: 'Deleting',
            }[v];
            return (
              <div key={v} className={styles.btnGrid}>
                <div style={{ fontSize: 13, fontWeight: 500, textTransform: 'capitalize' }}>
                  {v}
                </div>
                <div>
                  <Button variant={v}>{label}</Button>
                </div>
                <div className={styles.forceHover}>
                  <Button variant={v}>{label}</Button>
                </div>
                <div className={styles.forceFocus}>
                  <Button variant={v}>{label}</Button>
                </div>
                <div>
                  <Button variant={v} loading>
                    {busy}
                  </Button>
                </div>
                <div>
                  <Button variant={v} disabled>
                    {label}
                  </Button>
                </div>
              </div>
            );
          })}
          <div className={styles.btnFooter}>
            <Button size="lg">Start free trial</Button>
            <Button variant="secondary">
              <svg
                width="14"
                height="14"
                viewBox="0 0 16 16"
                fill="none"
                stroke="currentColor"
                strokeWidth="1.6"
              >
                <path d="M8 3v10M3 8h10" />
              </svg>
              Add account
            </Button>
            <Button variant="secondary" size="sm">
              Retry
            </Button>
            <Button variant="secondary" iconOnly aria-label="More">
              <svg width="16" height="16" viewBox="0 0 16 16" fill="currentColor">
                <circle cx="3" cy="8" r="1.4" />
                <circle cx="8" cy="8" r="1.4" />
                <circle cx="13" cy="8" r="1.4" />
              </svg>
            </Button>
            <Button
              variant="secondary"
              size="sm"
              loading={loading}
              onClick={() => setLoading((l) => !l)}
            >
              {loading ? 'Loading…' : 'Toggle loading'}
            </Button>
            <span className={styles.caption} style={{ marginLeft: 'auto' }}>
              lg 40 · with icon · compact 32 · icon-only
            </span>
          </div>
        </Card>
      </section>
    </>
  );
}
