'use client';

/**
 * Landing hero — "Describe it. It's done."
 *
 * A 30-second scripted demo of the assistant planning, writing, illustrating,
 * timing, publishing and analysing a month of posts, ending on the headline + CTA.
 * Ported from the Claude Design file `Hero J - Plan.dc.html`. The scene is drawn on a
 * fixed 1200×640 stage that is scaled to fit the section; every element's position
 * and opacity is a pure function of elapsed time `t`, driven by requestAnimationFrame.
 */
import React, { CSSProperties, ReactNode, useEffect, useRef, useState } from 'react';

import { SiteHeader } from '@/components/ds';

import {
  PLATFORM_COLORS as C,
  PLATFORM_NAMES as N,
  PlatformKey,
  platformLogo,
} from './hero-plan/platforms';

type Props = Record<string, unknown> | null;
const h = (type: string, props: Props, ...children: ReactNode[]) =>
  React.createElement(type, props, ...children);
const L = (k: PlatformKey, fill?: string) => platformLogo(k, fill);

const MONO_FONT = 'var(--font-mono)';
const MONO: CSSProperties = { fontFamily: MONO_FONT };

const W = 1200,
  H = 640,
  cx = 600,
  cy = 290,
  HDR = 68,
  PRE = 3.6,
  END = 30;

const clamp = (v: number, a = 0, b = 1) => Math.max(a, Math.min(b, v));
const out = (x: number) => 1 - Math.pow(1 - x, 3);
const outQ = (x: number) => 1 - Math.pow(1 - x, 4);
const spring = (x: number) => {
  if (x >= 1) return 1;
  const z = 0.55,
    w = 10;
  const d = Math.exp(-z * w * x);
  const q = Math.sqrt(1 - z * z);
  return 1 - d * (Math.cos(w * q * x) + (z / q) * Math.sin(w * q * x));
};

const MEDIA = [
  'https://images.unsplash.com/photo-1497366216548-37526070297c?w=600&q=80&auto=format&fit=crop',
  'https://images.unsplash.com/photo-1519389950473-47ba0277781c?w=600&q=80&auto=format&fit=crop',
  'https://images.unsplash.com/photo-1522202176988-66273c2fd55f?w=600&q=80&auto=format&fit=crop',
  'https://images.unsplash.com/photo-1553877522-43269d4ea984?w=600&q=80&auto=format&fit=crop',
  'https://images.unsplash.com/photo-1600880292203-757bb62b4baf?w=600&q=80&auto=format&fit=crop',
  'https://images.unsplash.com/photo-1542744173-8e7e53415bb0?w=600&q=80&auto=format&fit=crop',
];

// 12 posts across September: [day, platform, title, time]
const PLAN: [number, PlatformKey, string, string][] = [
  [2, 'li', 'Why we made pricing simple', '09:00'],
  [4, 'x', 'Founder AMA thread', '10:00'],
  [7, 'ig', 'Behind the scenes: the studio', '12:00'],
  [9, 'yt', 'Workshop recording', '16:30'],
  [11, 'x', 'Weekly changelog', '09:00'],
  [14, 'th', 'Three lessons from Q3', '13:00'],
  [16, 'fb', 'Customer story: Northbank', '11:15'],
  [18, 'ig', 'Carousel: 5 posting mistakes', '12:00'],
  [21, 'li', 'Case study: 30 posts in 30 days', '09:00'],
  [23, 'tt', 'Duet: a month of posts', '17:00'],
  [25, 'x', 'FAQ answers', '10:00'],
  [28, 'li', 'Q3 numbers', '09:00'],
];

const PROMPT =
  'Make our September marketing plan: content, visuals and the best times to post. Publish it and tell me what worked.';

const sparkle = () =>
  h(
    'svg',
    { width: 11, height: 11, viewBox: '0 0 16 16', fill: 'currentColor' },
    h('path', { d: 'M8 1l1.8 4.7L14.5 7.5l-4.7 1.8L8 14l-1.8-4.7L1.5 7.5l4.7-1.8z' })
  );
const tickIcon = () =>
  h(
    'svg',
    { width: 10, height: 10, viewBox: '0 0 10 10', fill: 'none', stroke: '#fff', strokeWidth: 2 },
    h('path', { d: 'M2 5l2.2 2.2L8 3' })
  );

/** Publish rail (port of Dash.publishProgress). stage: 0 preparing, 1 publishing, 2 live, -1 failed */
function publishProgress(stage: number, network: string) {
  const spin = h('span', {
    style: {
      width: 10,
      height: 10,
      borderRadius: '50%',
      border: '2px solid #1D4ED8',
      borderTopColor: 'transparent',
      animation: 'spin .8s linear infinite',
      display: 'inline-block',
    },
  });
  const tick = h(
    'svg',
    { width: 10, height: 10, viewBox: '0 0 10 10', fill: 'none', stroke: '#fff', strokeWidth: 1.8 },
    h('path', { d: 'M2 5l2.2 2.2L8 3' })
  );
  const dot = (state: string) =>
    h(
      'span',
      {
        style: {
          width: 20,
          height: 20,
          borderRadius: '50%',
          display: 'grid',
          placeItems: 'center',
          background: state === 'done' ? '#15803D' : state === 'fail' ? '#DC2626' : '#fff',
          border:
            state === 'done' || state === 'fail'
              ? 'none'
              : `2px solid ${state === 'cur' ? '#1D4ED8' : '#E2E8F0'}`,
          color: '#fff',
          fontSize: 11,
          fontWeight: 700,
        },
      },
      state === 'done' ? tick : state === 'fail' ? '!' : state === 'cur' ? spin : null
    );
  const lbl = (t: string, state: string, sub?: string) =>
    h(
      'span',
      {
        style: {
          fontSize: 13,
          fontWeight: 500,
          color:
            state === 'done'
              ? '#0F172A'
              : state === 'cur'
                ? '#1D4ED8'
                : state === 'fail'
                  ? '#DC2626'
                  : '#94A3B8',
          whiteSpace: 'nowrap',
        },
      },
      t,
      sub ? h('span', { style: { fontFamily: MONO_FONT, color: '#64748B', fontWeight: 400 } }, ' ' + sub) : null
    );
  const line = (on: boolean) =>
    h('span', { style: { flex: 1, height: 2, background: on ? '#15803D' : '#E2E8F0', margin: '0 10px' } });
  const s1 = stage >= 1 || stage === -1 ? 'done' : 'cur',
    s2 = stage === -1 ? 'fail' : stage >= 2 ? 'done' : stage === 1 ? 'cur' : 'idle',
    s3 = stage === 2 ? 'done' : 'idle';
  return h(
    'div',
    {
      style: {
        display: 'flex',
        alignItems: 'center',
        padding: '12px 14px',
        background: '#fff',
        border: '1px solid #E2E8F0',
        borderRadius: 8,
      },
    },
    h('div', { style: { display: 'flex', alignItems: 'center', gap: 8 } }, dot(s1), lbl('Prepared', s1)),
    line(s1 === 'done'),
    h(
      'div',
      { style: { display: 'flex', alignItems: 'center', gap: 8 } },
      dot(s2),
      lbl(stage === -1 ? 'Failed on ' + network : 'Publishing to ' + network, s2)
    ),
    line(s3 === 'done'),
    h(
      'div',
      { style: { display: 'flex', alignItems: 'center', gap: 8 } },
      dot(s3),
      lbl(stage === -1 ? 'Not posted' : 'Live', stage === -1 ? 'idle' : s3)
    )
  );
}

interface SceneOut {
  scene: ReactNode;
  finale: ReactNode;
  done: boolean;
}

/** Everything drawn on the 1200×640 stage (and the viewport-sized finale) for time `tr`. */
function renderScene(tr: number, vw: number, vh: number): SceneOut {
  const t = tr - PRE;
  const seg = (st: number, d: number) => clamp((t - st) / d);
  const idle = Math.max(0, t - END);
  const breathe = (k: number) => Math.sin(t * 0.9 + k) * (idle > 0 ? 4 : 1.2);
  const els: ReactNode[] = [];
  const exit = (at: number) => {
    const e = out(seg(at, 0.9));
    return { dy: -e * 260, op: 1 - e, sc: 1 - 0.06 * e };
  };
  const enter = (at: number) => {
    const e = spring(seg(at, 0.9));
    return { dy: (1 - e) * 80, op: clamp(e * 1.6), sc: 0.94 + 0.06 * e };
  };
  const card = (
    key: string,
    x: number,
    y: number,
    w: number,
    hh: number,
    children: ReactNode[],
    extra: CSSProperties = {}
  ) =>
    h(
      'div',
      {
        key,
        style: {
          position: 'absolute',
          left: x - w / 2,
          top: y - hh / 2,
          width: w,
          height: hh,
          borderRadius: 8,
          background: '#fff',
          border: '1px solid #E2E8F0',
          boxShadow: '0 1px 2px rgba(15,23,42,.04)',
          overflow: 'hidden',
          ...extra,
        },
      },
      ...children
    );
  const chip = (k: PlatformKey, label: string, st: string, extra: CSSProperties = {}) => {
    const col = C[k] === '#FFFC00' ? '#0F172A' : C[k];
    const cs =
      st === 'published'
        ? { bg: col, color: '#fff', border: col, bs: 'solid' }
        : st === 'scheduled'
          ? { bg: '#fff', color: col, border: col, bs: 'solid' }
          : st === 'publishing'
            ? { bg: '#FEF3C7', color: '#B45309', border: '#FDE68A', bs: 'solid' }
            : { bg: '#fff', color: '#64748B', border: '#94A3B8', bs: 'dashed' };
    return h(
      'span',
      {
        style: {
          display: 'flex',
          alignItems: 'center',
          gap: 4,
          height: 20,
          padding: '0 5px',
          borderRadius: 4,
          fontSize: 11,
          fontWeight: 500,
          background: cs.bg,
          color: cs.color,
          border: '1px ' + cs.bs + ' ' + cs.border,
          minWidth: 0,
          ...extra,
        },
      },
      h(
        'span',
        {
          style: {
            width: 12,
            height: 12,
            borderRadius: '50%',
            background: st === 'published' ? 'rgba(255,255,255,.25)' : C[k],
            display: 'grid',
            placeItems: 'center',
            flex: 'none',
          },
        },
        L(k, k === 'sc' ? '#0F172A' : '#fff')
      ),
      h('span', { style: { whiteSpace: 'nowrap', overflow: 'hidden', textOverflow: 'ellipsis', flex: 1 } }, label),
      st === 'publishing'
        ? h('span', {
            style: {
              width: 10,
              height: 10,
              borderRadius: '50%',
              border: '2px solid #B45309',
              borderTopColor: 'transparent',
              animation: 'spin .8s linear infinite',
              flex: 'none',
            },
          })
        : null
    );
  };

  // ---- S1 Plan card (0–3.6): themes + cadence appear
  const p1 = spring(seg(0.2, 1.0));
  if (p1 > 0) {
    const themes: [string, string, string][] = [
      ['Product story', '4 posts', '#1D4ED8'],
      ['Product', '3 posts', '#334155'],
      ['Customers', '3 posts', '#15803D'],
      ['Culture', '2 posts', '#B45309'],
    ];
    const pen = enter(0.2),
      pex2 = exit(3.6);
    const px = cx,
      py = cy - 20 + pen.dy + pex2.dy,
      psc = pen.sc * pex2.sc;
    const planFade = pen.op * pex2.op;
    els.push(
      card(
        'plan',
        px,
        py,
        520,
        250,
        [
          h(
            'div',
            { key: 'h', style: { padding: '14px 18px', borderBottom: '1px solid #F1F5F9', display: 'flex', alignItems: 'center', gap: 10 } },
            h('span', { style: { fontSize: 14, fontWeight: 600 } }, 'September plan'),
            h('span', { style: { fontSize: 11, fontWeight: 500, padding: '2px 7px', borderRadius: 5, background: '#EDE9FE', color: '#6D28D9' } }, 'Drafted by assistant'),
            h('span', { style: { marginLeft: 'auto', ...MONO, fontSize: 11, color: '#64748B' } }, '12 posts · 6 networks · 4 themes')
          ),
          h(
            'div',
            { key: 'b', style: { padding: '14px 18px', display: 'grid', gridTemplateColumns: '1fr 1fr', gap: '10px 16px' } },
            ...themes.map((th, i) => {
              const tt = out(seg(0.7 + i * 0.25, 0.6));
              return h(
                'div',
                { key: th[0], style: { display: 'flex', alignItems: 'center', gap: 10, opacity: tt, transform: 'translateY(' + (1 - tt) * 8 + 'px)' } },
                h('span', { style: { width: 10, height: 10, borderRadius: 3, background: th[2] } }),
                h('span', { style: { fontSize: 13, fontWeight: 500, flex: 1 } }, th[0]),
                h('span', { style: { ...MONO, fontSize: 11, color: '#64748B' } }, th[1])
              );
            })
          ),
          h(
            'div',
            { key: 'c', style: { padding: '0 18px 14px', display: 'flex', flexDirection: 'column', gap: 6, opacity: out(seg(1.4, 0.5)) } },
            h('span', { style: { fontSize: 11, fontWeight: 600, color: '#94A3B8', letterSpacing: '.04em', textTransform: 'uppercase' } }, 'Cadence'),
            h(
              'div',
              { style: { display: 'flex', gap: 3 } },
              ...Array.from({ length: 30 }, (_, i) => {
                const d = i + 1;
                const on = PLAN.some((p) => p[0] === d);
                const tt = out(seg(1.6 + i * 0.03, 0.4));
                return h('span', { key: i, style: { flex: 1, height: 18, borderRadius: 2, background: on ? '#1D4ED8' : '#F1F5F9', opacity: tt } });
              })
            ),
            h(
              'div',
              { style: { display: 'flex', justifyContent: 'space-between', ...MONO, fontSize: 10, color: '#94A3B8' } },
              h('span', null, 'SEP 1'),
              h('span', null, '~3 posts a week · never two days in a row'),
              h('span', null, 'SEP 30')
            )
          ),
        ],
        { transform: 'scale(' + psc + ')', opacity: planFade, transformOrigin: 'center' }
      )
    );
  }

  // ---- S2 Content (3.8–8.4): three drafts written live
  const c2 = spring(seg(3.9, 0.9));
  if (c2 > 0) {
    const drafts: [PlatformKey, string, string][] = [
      ['li', 'Acme Studio', 'Why we made pricing simple.\n\nMost teams spend more time counting seats, channels and posts than planning content. So we cut it to one plan, one price. Every feature, no limits, nothing to count.'],
      ['x', '@acme', "Three lessons from Q3: ship smaller, talk to customers weekly, never pay for tools you don't use."],
      ['ig', '@acme.studio', 'Behind the scenes at the studio. The whiteboard is real, the coffee is not optional. ☕\n\n#buildinpublic #smallbusiness'],
    ];
    const dex = exit(8.6);
    const fade = dex.op;
    const limits: Record<string, number> = { li: 3000, x: 280, ig: 2200 };
    drafts.forEach((d, i) => {
      const dt = spring(seg(4.1 + i * 0.35, 0.8));
      if (dt <= 0) return;
      const typed = Math.floor(clamp((t - 4.6 - i * 0.5) / 2.2) * d[2].length);
      const x = cx - 290 + i * 290,
        y = cy - 10 + breathe(i) + dex.dy;
      els.push(
        card(
          'draft' + i,
          x,
          y,
          270,
          230,
          [
            h(
              'div',
              { key: 'h', style: { padding: '12px 14px', display: 'flex', alignItems: 'center', gap: 8, borderBottom: '1px solid #F1F5F9' } },
              h('span', { style: { width: 26, height: 26, borderRadius: '50%', background: C[d[0]], display: 'grid', placeItems: 'center' } }, L(d[0])),
              h(
                'span',
                { style: { display: 'flex', flexDirection: 'column', lineHeight: 1.2 } },
                h('span', { style: { fontSize: 13, fontWeight: 500 } }, d[1]),
                h('span', { style: { fontSize: 11, color: '#64748B' } }, N[d[0]])
              ),
              h('span', { style: { marginLeft: 'auto', ...MONO, fontSize: 10, color: typed >= d[2].length ? '#15803D' : '#94A3B8' } }, typed >= d[2].length ? 'DRAFTED' : 'WRITING…')
            ),
            h(
              'div',
              { key: 'b', style: { padding: '12px 14px', fontSize: 13, lineHeight: 1.5, whiteSpace: 'pre-wrap', color: '#0F172A', height: 150, overflow: 'hidden' } },
              d[2].slice(0, typed),
              typed < d[2].length
                ? h('span', { style: { display: 'inline-block', width: 2, height: 14, background: '#6D28D9', verticalAlign: -2, marginLeft: 1, animation: 'caretBlink 1s steps(1) infinite' } })
                : null
            ),
            h(
              'div',
              { key: 'f', style: { position: 'absolute', left: 14, right: 14, bottom: 10, display: 'flex', justifyContent: 'space-between', ...MONO, fontSize: 10, color: '#94A3B8' } },
              h('span', null, Math.min(typed, d[2].length) + ' / ' + limits[d[0]]),
              h('span', null, 'v1')
            ),
          ],
          { opacity: clamp(dt * 1.6) * fade, transform: 'translateY(' + (1 - dt) * 60 + 'px) scale(' + (0.94 + 0.06 * dt) * dex.sc + ')' }
        )
      );
    });
  }

  // ---- S3 Visuals (8.8–12.6): image tiles generated and attached to drafts
  const v3 = spring(seg(8.9, 0.9));
  if (v3 > 0) {
    const vex = exit(13.0);
    const fade = vex.op;
    const cols = 3;
    const ratios = ['1.91:1', '1:1', '4:5', '16:9', '1:1', '9:16'];
    const plats: PlatformKey[] = ['li', 'x', 'ig', 'yt', 'fb', 'tt'];
    MEDIA.forEach((url, i) => {
      const vt = spring(seg(9.2 + i * 0.28, 0.7));
      if (vt <= 0) return;
      const rev = outQ(seg(9.6 + i * 0.28, 0.9));
      const col = i % cols,
        row = Math.floor(i / cols);
      const x = cx - 190 + col * 190,
        y = cy - 40 + row * 150 + breathe(i + 2) + vex.dy + (1 - vt) * 60;
      els.push(
        h(
          'div',
          {
            key: 'vis' + i,
            style: { position: 'absolute', left: x - 85, top: y - 62, width: 170, height: 124, borderRadius: 8, overflow: 'hidden', border: '1px solid #E2E8F0', boxShadow: '0 1px 2px rgba(15,23,42,.04)', opacity: clamp(vt * 1.5) * fade, transform: 'scale(' + (0.9 + 0.1 * vt) * vex.sc + ')', background: '#F1F5F9' },
          },
          h('div', { style: { position: 'absolute', inset: 0, backgroundImage: 'url(' + url + ')', backgroundSize: 'cover', backgroundPosition: 'center', clipPath: 'inset(0 ' + (1 - rev) * 100 + '% 0 0)', filter: 'saturate(' + (0.6 + 0.4 * rev) + ')' } }),
          rev < 1 ? h('div', { style: { position: 'absolute', top: 0, bottom: 0, left: rev * 100 + '%', width: 2, background: '#6D28D9', boxShadow: '0 0 12px #6D28D9' } }) : null,
          h(
            'div',
            { style: { position: 'absolute', left: 8, bottom: 8, display: 'flex', gap: 4, opacity: out(seg(10.4 + i * 0.28, 0.4)) } },
            h('span', { style: { fontSize: 10, fontWeight: 500, padding: '2px 6px', borderRadius: 4, background: 'rgba(15,23,42,.75)', color: '#fff', ...MONO } }, ratios[i]),
            h('span', { style: { width: 16, height: 16, borderRadius: '50%', background: C[plats[i]], display: 'grid', placeItems: 'center' } }, L(plats[i]))
          )
        )
      );
    });
    const lt = out(seg(9.0, 0.6));
    els.push(
      h(
        'div',
        { key: 'vislbl', style: { position: 'absolute', left: cx - 275, top: cy - 135 + vex.dy, display: 'flex', alignItems: 'center', gap: 8, fontSize: 12, color: '#64748B', opacity: lt * fade } },
        h('span', { style: { width: 20, height: 20, borderRadius: 6, background: '#EDE9FE', color: '#6D28D9', display: 'grid', placeItems: 'center' } }, sparkle()),
        h('span', null, 'Generating visuals · cropped per network')
      )
    );
  }

  // ---- S4 Timing (13.2–17.0): month calendar; chips drop onto best slots; heat overlay
  const c4 = spring(seg(13.3, 0.9));
  const cex = exit(23.0);
  const calFade = cex.op;
  if (c4 > 0) {
    const cw = 680,
      chh = 330;
    const x = cx - cw / 2,
      y = cy - chh / 2 - 10 + cex.dy + (1 - c4) * 60;
    const cellH = (chh - 52) / 5;
    const off = 1; // Sep 1 2026 = Tuesday
    const inner: ReactNode[] = [];
    inner.push(
      h(
        'div',
        { key: 'hd', style: { display: 'flex', alignItems: 'center', gap: 10, padding: '10px 14px', borderBottom: '1px solid #E2E8F0' } },
        h('span', { style: { fontSize: 14, fontWeight: 600 } }, 'September 2026'),
        h('span', { style: { ...MONO, fontSize: 11, color: '#64748B' } }, t < 17 ? 'placing 12 posts at best times…' : '12 scheduled · Tue & Thu mornings'),
        h(
          'span',
          { style: { marginLeft: 'auto', display: 'inline-flex', padding: 2, background: '#F1F5F9', borderRadius: 6, gap: 2 } },
          h('span', { style: { height: 22, padding: '0 8px', borderRadius: 4, fontSize: 11, fontWeight: 500, background: '#fff', boxShadow: '0 1px 2px rgba(15,23,42,.08)', display: 'grid', placeItems: 'center' } }, 'Month'),
          h('span', { style: { height: 22, padding: '0 8px', fontSize: 11, fontWeight: 500, color: '#64748B', display: 'grid', placeItems: 'center' } }, 'Week')
        )
      )
    );
    inner.push(
      h(
        'div',
        { key: 'dow', style: { display: 'grid', gridTemplateColumns: 'repeat(7,1fr)', borderBottom: '1px solid #E2E8F0', background: '#F8FAFC' } },
        ...['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'].map((d) =>
          h('span', { key: d, style: { padding: '4px 8px', fontSize: 10, fontWeight: 600, color: '#64748B', letterSpacing: '.04em', textTransform: 'uppercase' } }, d)
        )
      )
    );
    const heat = out(seg(13.9, 0.8)) * (1 - out(seg(16.6, 0.6)));
    const cells: ReactNode[] = [];
    for (let i = 0; i < 35; i++) {
      const d = i - off + 1;
      const inM = d >= 1 && d <= 30;
      const dow = i % 7;
      const good = inM && dow < 5 && (dow === 1 || dow === 3);
      const plans = PLAN.filter((p) => p[0] === d);
      cells.push(
        h(
          'div',
          { key: i, style: { position: 'relative', height: cellH, borderRight: '1px solid #F1F5F9', borderBottom: '1px solid #F1F5F9', padding: 4, background: inM ? (good ? 'rgba(29,78,216,' + 0.1 * heat + ')' : '#fff') : '#FAFBFC', display: 'flex', flexDirection: 'column', gap: 2, minWidth: 0 } },
          h('span', { style: { ...MONO, fontSize: 10, color: inM ? '#0F172A' : '#CBD5E1', alignSelf: 'flex-end' } }, inM ? d : ''),
          ...plans.map((p, j) => {
            const idx = PLAN.indexOf(p);
            const dt = spring(seg(14.4 + idx * 0.2, 0.6));
            const st = t >= 19.6 + idx * 0.16 + 0.5 ? 'published' : t >= 19.6 + idx * 0.16 ? 'publishing' : 'scheduled';
            return h(
              'div',
              { key: j, style: { opacity: clamp(dt * 1.5), transform: 'translateY(' + (1 - dt) * -40 + 'px) scale(' + (0.8 + 0.2 * dt) + ')', transformOrigin: 'top center' } },
              chip(p[1], p[3] + ' ' + p[2], st)
            );
          })
        )
      );
    }
    inner.push(h('div', { key: 'grid', style: { display: 'grid', gridTemplateColumns: 'repeat(7,1fr)' } }, ...cells));
    els.push(card('cal', cx, y + chh / 2, cw, chh, inner, { opacity: clamp(c4 * 1.5) * calFade, transform: 'scale(' + (0.94 + 0.06 * c4) * cex.sc + ')' }));
    const ht = out(seg(13.9, 0.6)) * (1 - out(seg(16.6, 0.6)));
    if (ht > 0)
      els.push(
        h(
          'div',
          { key: 'heatlbl', style: { position: 'absolute', left: x, top: y - 26, display: 'flex', alignItems: 'center', gap: 8, fontSize: 12, color: '#64748B', opacity: ht } },
          h('span', { style: { width: 14, height: 8, borderRadius: 2, background: 'rgba(29,78,216,.25)' } }),
          'Your audience is most active Tue & Thu, 09:00–13:00 · placing posts there'
        )
      );
  }

  // ---- S5 Confirm (17.2–19.4): confirm card over calendar
  const cf = spring(seg(17.3, 0.7)) * (1 - out(seg(19.4, 0.5)));
  if (cf > 0) {
    const pressed = t >= 18.9;
    els.push(
      card(
        'confirm',
        cx,
        cy + 20 + cex.dy,
        440,
        140,
        [
          h('div', { key: 't', style: { padding: '16px 20px 8px', fontSize: 16, fontWeight: 600 } }, 'Schedule 12 posts for September?'),
          h('div', { key: 'b', style: { padding: '0 20px', fontSize: 13, color: '#64748B', lineHeight: 1.5 } }, '6 networks · Tue/Thu mornings · you can edit any post before it goes out.'),
          h(
            'div',
            { key: 'a', style: { position: 'absolute', right: 16, bottom: 14, display: 'flex', gap: 8 } },
            h('span', { style: { height: 32, padding: '0 12px', borderRadius: 6, border: '1px solid #CBD5E1', background: '#fff', fontSize: 13, fontWeight: 500, display: 'grid', placeItems: 'center' } }, 'Edit plan'),
            h(
              'span',
              { style: { height: 32, padding: '0 12px', borderRadius: 6, background: pressed ? '#15803D' : '#1D4ED8', color: '#fff', fontSize: 13, fontWeight: 500, display: 'flex', alignItems: 'center', gap: 6, transform: 'scale(' + (pressed && t < 19.1 ? 0.94 : 1) + ')', transition: 'all .15s' } },
              ...(pressed ? [tickIcon(), 'Confirmed'] : ['Confirm'])
            )
          ),
        ],
        { opacity: clamp(cf * 1.5), transform: 'scale(' + (0.92 + 0.08 * cf) + ')', zIndex: 30, boxShadow: '0 16px 40px rgba(15,23,42,.14)' }
      )
    );
  }

  // ---- S6 Publish (19.6–22.6): publish-progress rail below calendar
  const pp = spring(seg(19.5, 0.7)) * (1 - out(seg(23.0, 0.6)));
  if (pp > 0) {
    const idx = Math.min(11, Math.max(0, Math.floor((t - 19.6) / 0.16)));
    const cur = PLAN[idx];
    const stage = t < 19.7 ? 0 : t >= 21.7 ? 2 : 1;
    els.push(
      h(
        'div',
        { key: 'pub', style: { position: 'absolute', left: cx - 340, top: cy + 170 + cex.dy, width: 680, opacity: clamp(pp * 1.5) * calFade, transform: 'translateY(' + (1 - pp) * 10 + 'px)' } },
        publishProgress(stage, N[cur[1]]),
        h(
          'div',
          { style: { display: 'flex', justifyContent: 'space-between', ...MONO, fontSize: 10, color: '#94A3B8', padding: '6px 4px 0' } },
          h('span', null, 'Sep 2 → Sep 28 · compressed'),
          h('span', null, Math.min(12, Math.floor(clamp((t - 19.6) / 2.0) * 12)) + ' / 12 published')
        )
      )
    );
  }

  // ---- S7 Insights (23.2–): stat cards + bar chart, count-up
  const ins = spring(seg(23.3, 0.9));
  if (ins > 0) {
    const T = outQ(seg(23.7, 1.6));
    const bars = [3.2, 5.1, 4.4, 8.9, 6.1, 2.2, 7.4, 5.6, 9.3, 6.8, 4.1, 7.9];
    const mx = 9.5;
    const stat = (label: string, val: string, sub: string) =>
      h(
        'div',
        { style: { display: 'flex', flexDirection: 'column', gap: 4, padding: '12px 14px', border: '1px solid #E2E8F0', borderRadius: 8, background: '#fff' } },
        h('span', { style: { fontSize: 11, color: '#64748B' } }, label),
        h('span', { style: { ...MONO, fontSize: 22, letterSpacing: '-.02em' } }, val),
        h('span', { style: { fontSize: 11, color: '#15803D' } }, sub)
      );
    const iex = exit(29.0);
    els.push(
      card(
        'ins',
        cx - 150,
        cy - 20 + breathe(9) + iex.dy + (1 - ins) * 60,
        600,
        300,
        [
          h(
            'div',
            { key: 'h', style: { padding: '12px 16px', borderBottom: '1px solid #F1F5F9', display: 'flex', alignItems: 'center', gap: 10 } },
            h('span', { style: { fontSize: 14, fontWeight: 600 } }, 'September · impressions by post'),
            h('span', { style: { ...MONO, fontSize: 11, color: '#64748B' } }, 'first 30 days'),
            h(
              'span',
              { style: { marginLeft: 'auto', display: 'inline-flex', padding: 2, background: '#F1F5F9', borderRadius: 6, gap: 2 } },
              ...['7D', '30D', '90D'].map((p) =>
                h('span', { key: p, style: { height: 22, padding: '0 8px', borderRadius: 4, fontSize: 11, fontWeight: 500, ...MONO, background: p === '30D' ? '#fff' : 'transparent', boxShadow: p === '30D' ? '0 1px 2px rgba(15,23,42,.08)' : 'none', color: p === '30D' ? '#0F172A' : '#64748B', display: 'grid', placeItems: 'center' } }, p)
              )
            )
          ),
          h(
            'div',
            { key: 'stats', style: { padding: '12px 16px 0', display: 'grid', gridTemplateColumns: 'repeat(4,1fr)', gap: 10 } },
            stat('Reach', (37.3 * T).toFixed(1) + 'k', '+212% vs Aug'),
            stat('Engagement', (4.8 * T).toFixed(1) + '%', 'above 3.1% avg'),
            stat('Clicks', Math.round(1284 * T).toLocaleString('en-US'), '61% from LinkedIn'),
            stat('Saves', '$' + Math.round(60 * T) + '/mo', 'vs a subscription tool')
          ),
          h(
            'div',
            { key: 'bars', style: { padding: '14px 16px 0', display: 'flex', alignItems: 'flex-end', gap: 6, height: 120, borderBottom: '1px solid #E2E8F0', margin: '0 16px' } },
            ...bars.map((v, i) => {
              const g = spring(seg(24.0 + i * 0.08, 0.8));
              return h(
                'div',
                { key: i, style: { flex: 1, display: 'flex', flexDirection: 'column', alignItems: 'center', gap: 3 } },
                h('span', { style: { ...MONO, fontSize: 9, color: '#64748B', opacity: g } }, (v * g).toFixed(1) + 'k'),
                h('div', { style: { width: '100%', height: (v / mx) * 84 * g, borderRadius: '3px 3px 0 0', background: i === 8 ? '#1D4ED8' : C[PLAN[i][1]] === '#FFFC00' ? '#EAB308' : i === 3 || i === 8 ? '#1D4ED8' : '#CBD5E1' } })
              );
            })
          ),
          h(
            'div',
            { key: 'ax', style: { padding: '6px 32px 0', display: 'flex', gap: 6 } },
            ...PLAN.map((p, i) =>
              h('span', { key: i, style: { flex: 1, display: 'grid', placeItems: 'center' } }, h('span', { style: { width: 14, height: 14, borderRadius: '50%', background: C[p[1]], display: 'grid', placeItems: 'center' } }, L(p[1])))
            )
          ),
        ],
        { opacity: clamp(ins * 1.5) * iex.op, transform: 'scale(' + (0.92 + 0.08 * ins) * iex.sc + ')' }
      )
    );
    // analysis card
    const an = spring(seg(25.2, 0.9));
    if (an > 0) {
      const lines = [
        'LinkedIn carried the month: 61% of clicks from 3 posts.',
        'Tue 09:00 beat Thu 13:00 by 2.3×. Shift October there.',
        'Carousels out-performed single images 1.8× on Instagram.',
      ];
      const typedN = Math.floor(seg(25.7, 2.6) * lines.join(' ').length);
      let acc2 = 0;
      els.push(
        card(
          'an',
          cx + 290,
          cy - 20 + breathe(10) + iex.dy + (1 - an) * 60,
          260,
          300,
          [
            h(
              'div',
              { key: 'h', style: { padding: '12px 14px', display: 'flex', alignItems: 'center', gap: 8, fontSize: 12, color: '#64748B', borderBottom: '1px solid #F1F5F9' } },
              h('span', { style: { width: 20, height: 20, borderRadius: 6, background: '#EDE9FE', color: '#6D28D9', display: 'grid', placeItems: 'center' } }, sparkle()),
              h('span', { style: { fontWeight: 600, color: '#0F172A' } }, 'Assistant'),
              h('span', null, 'read the numbers')
            ),
            h(
              'div',
              { key: 'b', style: { padding: '12px 14px', display: 'flex', flexDirection: 'column', gap: 10, fontSize: 12.5, lineHeight: 1.45, color: '#0F172A' } },
              ...lines.map((ln, i) => {
                const start = acc2;
                acc2 += ln.length + 1;
                const shown = clamp((typedN - start) / ln.length);
                return h(
                  'div',
                  { key: i, style: { display: 'flex', gap: 8, opacity: shown > 0 ? 1 : 0 } },
                  h('span', { style: { ...MONO, fontSize: 11, color: '#94A3B8', flex: 'none' } }, String(i + 1) + '.'),
                  h('span', null, ln.slice(0, Math.floor(shown * ln.length)))
                );
              })
            ),
            h(
              'div',
              { key: 'cta', style: { position: 'absolute', left: 14, right: 14, bottom: 12, display: 'flex', flexDirection: 'column', gap: 6, opacity: out(seg(28.4, 0.5)) } },
              h('span', { style: { height: 30, borderRadius: 6, background: '#1D4ED8', color: '#fff', fontSize: 12, fontWeight: 500, display: 'grid', placeItems: 'center' } }, 'Draft October with these'),
              h('span', { style: { height: 30, borderRadius: 6, border: '1px solid #CBD5E1', fontSize: 12, fontWeight: 500, display: 'grid', placeItems: 'center' } }, 'Move Thu posts to Tue 09:00')
            ),
          ],
          { opacity: clamp(an * 1.5) * iex.op, transform: 'scale(' + (0.92 + 0.08 * an) * iex.sc + ')' }
        )
      );
    }
  }

  // ---- assistant prompt bar
  const pTyped = PROMPT.slice(0, Math.floor(clamp((tr - 0.4) / 2.6) * PROMPT.length));
  const promptDone = tr > 3.0;
  const barIn = spring(clamp((tr - 0.1) / 0.8));
  const pex = exit(0.0);
  {
    const bw = 640,
      bh = 56;
    const bx = cx,
      by = cy + pex.dy;
    els.push(
      h(
        'div',
        { key: 'prompt', style: { position: 'absolute', left: bx - bw / 2, top: by - bh / 2, width: bw, height: bh, borderRadius: bh / 2, background: '#fff', border: '1px solid #CBD5E1', boxShadow: '0 4px 12px rgba(15,23,42,.08)', display: 'flex', alignItems: 'center', gap: 12, padding: '0 16px 0 14px', opacity: barIn * pex.op, transform: 'scale(' + (0.9 + 0.1 * barIn) * pex.sc + ')', zIndex: 30, overflow: 'hidden' } },
        h('span', { style: { width: 26, height: 26, borderRadius: 8, background: '#EDE9FE', color: '#6D28D9', display: 'grid', placeItems: 'center', flex: 'none' } }, h('svg', { width: 13, height: 13, viewBox: '0 0 16 16', fill: 'currentColor' }, h('path', { d: 'M8 1l1.8 4.7L14.5 7.5l-4.7 1.8L8 14l-1.8-4.7L1.5 7.5l4.7-1.8z' }))),
        h(
          'span',
          { style: { flex: 1, fontSize: 15, letterSpacing: '-.01em', whiteSpace: 'nowrap', overflow: 'hidden', textOverflow: 'ellipsis', color: '#0F172A' } },
          pTyped,
          !promptDone ? h('span', { style: { display: 'inline-block', width: 2, height: 16, background: '#6D28D9', verticalAlign: -3, marginLeft: 2, animation: 'caretBlink 1s steps(1) infinite' } }) : null
        ),
        h('span', { style: { height: 32, padding: '0 12px', borderRadius: 6, background: promptDone ? '#1D4ED8' : '#F1F5F9', color: promptDone ? '#fff' : '#94A3B8', fontSize: 12, fontWeight: 500, display: 'flex', alignItems: 'center', transition: 'background .3s' } }, promptDone ? 'Running' : 'Go')
      )
    );
  }

  // ---- tool-call step rail
  const steps: [number, number, string, string | (() => string), string?][] = [
    [0.0, 3.4, 'Plan the month', '4 themes · 12 posts · 6 networks'],
    [3.8, 8.4, 'Write the content', () => Math.min(12, Math.max(0, Math.floor((t - 4.6) / 0.6) + 1)) + ' of 12 drafted'],
    [8.8, 12.6, 'Generate visuals', () => Math.min(12, Math.max(0, Math.floor((t - 9.2) / 0.3) + 1)) + ' of 12 · cropped per network'],
    [13.2, 17.0, 'Pick best times', 'Audience peaks Tue & Thu mornings'],
    [17.2, 19.4, 'Schedule 12 posts', 'Needs your confirm', 'confirm'],
    [19.6, 22.8, 'Publish', () => Math.min(12, Math.floor(clamp((t - 19.6) / 2.0) * 12)) + ' of 12 published'],
    [23.2, 25.0, 'Collect insights', 'First 30 days'],
    [25.2, 28.6, 'Analyse', '3 findings · 2 suggestions'],
  ];
  const visible = t >= 29.0 ? [] : steps.filter((st) => t >= st[0]).slice(-1);
  visible.forEach((st, i) => {
    const [t0, t1, title, sub, kind] = st;
    const isDone = t >= t1;
    const isConfirm = kind === 'confirm';
    const pressed = isConfirm && t >= 18.9;
    const inT = spring(seg(t0, 0.6));
    const slot = visible.length - 1 - i;
    const y = 584;
    const n = visible.length;
    const gap = 16,
      w = 350;
    const total = n * w + (n - 1) * gap;
    const xL = cx - total / 2 + (n - 1 - slot) * (w + gap);
    els.push(
      h(
        'div',
        { key: 'step' + t0, style: { position: 'absolute', left: xL, top: y + breathe(11 + slot), width: 350, height: 52, borderRadius: 8, background: '#fff', border: '1px solid ' + (isConfirm && !isDone ? '#1D4ED8' : '#E2E8F0'), boxShadow: '0 1px 2px rgba(15,23,42,.04)', display: 'flex', alignItems: 'center', gap: 10, padding: '0 12px', opacity: clamp(inT * 2) * (slot === 1 ? 0.6 : 1), transform: 'translateX(' + (1 - inT) * 24 + 'px)', zIndex: 25 } },
        h(
          'span',
          { style: { width: 22, height: 22, borderRadius: '50%', background: isDone ? '#15803D' : '#fff', border: '2px solid ' + (isDone ? '#15803D' : isConfirm ? '#1D4ED8' : '#CBD5E1'), display: 'grid', placeItems: 'center', flex: 'none', transition: 'all .3s' } },
          isDone ? tickIcon() : isConfirm ? null : h('span', { style: { width: 10, height: 10, borderRadius: '50%', border: '2px solid #1D4ED8', borderTopColor: 'transparent', animation: 'spin .8s linear infinite' } })
        ),
        h(
          'span',
          { style: { display: 'flex', flexDirection: 'column', lineHeight: 1.2, minWidth: 0, flex: 1 } },
          h('span', { style: { fontSize: 12.5, fontWeight: 600, whiteSpace: 'nowrap' } }, title),
          h('span', { style: { fontSize: 11, color: '#64748B', whiteSpace: 'nowrap', overflow: 'hidden', textOverflow: 'ellipsis' } }, typeof sub === 'function' ? sub() : sub)
        ),
        isConfirm
          ? h('span', { style: { height: 26, padding: '0 10px', borderRadius: 5, background: pressed ? '#15803D' : '#1D4ED8', color: '#fff', fontSize: 11.5, fontWeight: 500, display: 'flex', alignItems: 'center', transform: 'scale(' + (pressed && t < 19.1 ? 0.92 : 1) + ')', transition: 'all .15s' } }, pressed ? 'Confirmed' : 'Confirm')
          : h('span', { style: { ...MONO, fontSize: 10, color: isDone ? '#15803D' : '#94A3B8' } }, isDone ? 'DONE' : '…')
      )
    );
  });

  // ---- finale backdrop: posts (left) → hub → insights (right), organised by network
  const fT = out(seg(29.2, 1.4));
  let finale: ReactNode = null;
  if (fT > 0 && vw >= 1100) {
    const W2 = vw || 1400,
      H2 = vh || 800;
    const hub = [W2 / 2, H2 * 0.56];
    const groups: [PlatformKey, string[]][] = [
      ['li', ['Why we made pricing simple', 'Case study: 30 posts']],
      ['x', ['Three lessons from Q3', 'Weekly changelog', 'FAQ answers']],
      ['ig', ['Behind the scenes', 'Carousel: 5 mistakes']],
      ['fb', ['Customer story: Northbank']],
      ['yt', ['Workshop recording']],
      ['th', ['Three lessons · thread']],
      ['tt', ['Duet: what it buys']],
    ];
    const ins2: [string, string, string][] = [
      ['Reach', '37.3k', '+212% vs August'],
      ['Engagement', '4.8%', 'above your 3.1% avg'],
      ['Clicks', '1,284', '61% from LinkedIn'],
      ['Best time', 'Tue 09:00', '2.3× more active'],
      ['Top format', 'Carousel', '1.8× single image'],
      ['Next', 'October plan', 'drafted from these'],
    ];
    const leftX = Math.max(40, W2 * 0.06),
      rightX = Math.min(W2 - 40, W2 * 0.94);
    const colW = 250;
    const gh = (H2 * 0.72) / groups.length;
    const top = H2 * 0.14;
    const lines: ReactNode[] = [],
      dots: ReactNode[] = [],
      items: ReactNode[] = [];
    groups.forEach((g, i) => {
      const [k, titles] = g;
      const d = out(clamp((fT * 1.5 - i * 0.07) / 0.6));
      const y = top + i * gh + gh / 2;
      const x = leftX;
      items.push(
        h(
          'div',
          { key: 'g' + i, style: { position: 'absolute', left: x, top: y - 14, width: colW, display: 'flex', alignItems: 'center', gap: 8, opacity: d * 0.9, transform: 'translateX(' + (1 - d) * -20 + 'px)' } },
          h('span', { style: { width: 26, height: 26, borderRadius: '50%', background: C[k], display: 'grid', placeItems: 'center', flex: 'none' } }, L(k, k === 'sc' ? '#0F172A' : '#fff')),
          h(
            'span',
            { style: { display: 'flex', flexDirection: 'column', minWidth: 0, lineHeight: 1.25 } },
            h('span', { style: { fontSize: 12, fontWeight: 600 } }, N[k], ' ', h('span', { style: { ...MONO, fontSize: 10, color: '#64748B', fontWeight: 400 } }, titles.length + ' published')),
            h('span', { style: { fontSize: 11.5, color: '#475569', whiteSpace: 'nowrap', overflow: 'hidden', textOverflow: 'ellipsis' } }, titles.join(' · '))
          )
        )
      );
      const x2 = x + colW + 8;
      lines.push(h('path', { key: 'l' + i, d: 'M' + x2 + ' ' + y + ' C ' + (x2 + (hub[0] - x2) * 0.5) + ' ' + y + ', ' + (x2 + (hub[0] - x2) * 0.5) + ' ' + hub[1] + ', ' + (hub[0] - 30) + ' ' + hub[1], fill: 'none', stroke: '#CBD5E1', strokeWidth: 1.2, strokeDasharray: '3 5', opacity: d }));
      const p = (t * 0.22 + i * 0.14) % 1;
      const bx = x2 + (hub[0] - 30 - x2) * p;
      const by = y + (hub[1] - y) * (3 * p * p - 2 * p * p * p);
      dots.push(h('circle', { key: 'd' + i, cx: bx, cy: by, r: 2.5, fill: C[k] === '#FFFC00' ? '#EAB308' : C[k], opacity: d * Math.sin(p * Math.PI) }));
    });
    const ih = (H2 * 0.66) / ins2.length;
    const itop = H2 * 0.17;
    ins2.forEach((row, i) => {
      const [lb, val, sub] = row;
      const d = out(clamp((fT * 1.5 - 0.3 - i * 0.07) / 0.6));
      const y = itop + i * ih + ih / 2;
      const x = rightX - colW;
      items.push(
        h(
          'div',
          { key: 'i' + i, style: { position: 'absolute', left: x, top: y - 18, width: colW, display: 'flex', alignItems: 'baseline', gap: 10, opacity: d * 0.9, transform: 'translateX(' + (1 - d) * 20 + 'px)' } },
          h('span', { style: { ...MONO, fontSize: 18, letterSpacing: '-.02em', color: '#0F172A', minWidth: 90 } }, val),
          h(
            'span',
            { style: { display: 'flex', flexDirection: 'column', lineHeight: 1.25 } },
            h('span', { style: { fontSize: 12, fontWeight: 600 } }, lb),
            h('span', { style: { fontSize: 11, color: '#15803D' } }, sub)
          )
        )
      );
      const x1 = x - 8;
      lines.push(h('path', { key: 'r' + i, d: 'M' + (hub[0] + 30) + ' ' + hub[1] + ' C ' + (hub[0] + (x1 - hub[0]) * 0.5) + ' ' + hub[1] + ', ' + (hub[0] + (x1 - hub[0]) * 0.5) + ' ' + y + ', ' + x1 + ' ' + y, fill: 'none', stroke: '#CBD5E1', strokeWidth: 1.2, strokeDasharray: '3 5', opacity: d }));
      const p = (t * 0.22 + 0.5 + i * 0.13) % 1;
      const bx = hub[0] + 30 + (x1 - hub[0] - 30) * p;
      const by = hub[1] + (y - hub[1]) * (3 * p * p - 2 * p * p * p);
      dots.push(h('circle', { key: 'e' + i, cx: bx, cy: by, r: 2.5, fill: '#1D4ED8', opacity: d * Math.sin(p * Math.PI) }));
    });
    const colLbl = (x: number, txt: string, align: string) =>
      h('div', { key: txt, style: { position: 'absolute', left: x, top: H2 * 0.09, width: colW, ...MONO, fontSize: 10, letterSpacing: '.08em', color: '#94A3B8', textAlign: align, opacity: fT } }, txt);
    finale = h(
      'div',
      { style: { position: 'absolute', inset: 0, opacity: fT, pointerEvents: 'none' } },
      h('svg', { style: { position: 'absolute', inset: 0, width: '100%', height: '100%' } }, ...lines, ...dots, h('circle', { cx: hub[0], cy: hub[1], r: 26, fill: '#EFF4FF', stroke: '#DBE4FF' }), h('circle', { cx: hub[0], cy: hub[1], r: 8, fill: '#1D4ED8' })),
      colLbl(leftX, 'PUBLISHED THIS MONTH', 'left'),
      colLbl(rightX - colW, 'WHAT THE ASSISTANT LEARNED', 'right'),
      ...items
    );
  }

  const scene = h('div', { style: { position: 'absolute', inset: 0 } }, ...els);
  return { scene, finale, done: t >= 29.6 };
}

export default function HeroPlan() {
  const ref = useRef<HTMLElement>(null);
  const elapsed = useRef(0);
  const lastFrame = useRef(0);
  const visible = useRef(true);
  const intersecting = useRef(true);
  const [t, setT] = useState(0);
  const [box, setBox] = useState({ vw: 1400, vh: 800, scale: 1, offX: 100, offY: 80 });

  // Clock: rAF while the section is on screen; reduced-motion jumps straight to the finale.
  useEffect(() => {
    const el = ref.current;
    if (!el) return;
    const reduce = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    let raf = 0;
    elapsed.current = reduce ? (END + PRE) * 1000 : 0;
    lastFrame.current = performance.now();
    visible.current = document.visibilityState === 'visible';
    const tick = (now: number) => {
      if (!reduce && visible.current && intersecting.current) {
        elapsed.current += Math.min(Math.max(0, now - lastFrame.current), 100);
      }
      lastFrame.current = now;
      setT(reduce ? END + PRE : elapsed.current / 1000);
      raf = requestAnimationFrame(tick);
    };
    raf = requestAnimationFrame(tick);
    const io = new IntersectionObserver(([e]) => {
      intersecting.current = e.isIntersecting;
    });
    io.observe(el);
    const onVisibilityChange = () => {
      visible.current = document.visibilityState === 'visible';
      lastFrame.current = performance.now();
    };
    document.addEventListener('visibilitychange', onVisibilityChange);
    const measure = () => {
      const Wd = el.clientWidth,
        Hd = el.clientHeight;
      const sc = Math.min(Wd / W, (Hd - HDR - 24) / H);
      setBox({ vw: Wd, vh: Hd, scale: sc, offX: (Wd - W * sc) / 2, offY: HDR + Math.max(12, (Hd - HDR - H * sc) / 2) });
    };
    const ro = new ResizeObserver(measure); // fires once on observe, then on every resize
    ro.observe(el);
    return () => {
      cancelAnimationFrame(raf);
      io.disconnect();
      ro.disconnect();
      document.removeEventListener('visibilitychange', onVisibilityChange);
    };
  }, []);

  const seek = (sec: number) => {
    elapsed.current = sec * 1000;
    lastFrame.current = performance.now();
    setT(sec);
  };

  const { scene, finale, done } = renderScene(t, box.vw, box.vh);

  return (
    <section
      ref={ref}
      aria-label="PayToSocial assistant demo"
      style={{ position: 'relative', height: '100vh', minHeight: 640, overflow: 'hidden', background: '#FFFFFF', color: '#0F172A' }}
    >
      {/* stage */}
      <div
        aria-hidden="true"
        style={{ position: 'absolute', inset: 0, zIndex: 0, overflow: 'hidden' }}
      >
        <div style={{ position: 'absolute', inset: 0, backgroundImage: 'radial-gradient(#E2E8F0 1px,transparent 1px)', backgroundSize: '28px 28px', backgroundPosition: '14px 14px' }} />
        {finale}
        <div style={{ position: 'absolute', left: box.offX, top: box.offY, width: W, height: H, transformOrigin: '0 0', transform: `scale(${box.scale})` }}>
          {scene}
        </div>
      </div>

      <div style={{ position: 'relative', zIndex: 20 }}>
        <SiteHeader />
      </div>

      {/* final overlay */}
      <div
        style={{ position: 'absolute', inset: 0, zIndex: 12, display: 'flex', flexDirection: 'column', justifyContent: 'center', alignItems: 'center', textAlign: 'center', gap: 22, padding: '0 24px 60px', background: box.vw >= 1100 ? 'linear-gradient(90deg,rgba(255,255,255,0) 22%,rgba(255,255,255,.96) 36%,rgba(255,255,255,.96) 64%,rgba(255,255,255,0) 78%)' : 'rgba(255,255,255,.96)', pointerEvents: done ? 'auto' : 'none', opacity: done ? 1 : 0, transform: done ? 'none' : 'translateY(16px)', transition: 'opacity .8s cubic-bezier(.2,.8,.2,1),transform .8s cubic-bezier(.2,.8,.2,1)' }}
      >
        <h1 style={{ margin: 0, fontSize: 'clamp(40px, 6vw, 72px)', lineHeight: 0.98, letterSpacing: '-.04em', fontWeight: 600, maxWidth: 760, textWrap: 'balance', textShadow: '0 2px 0 #fff,0 0 40px #F8FAFC,0 0 80px #F8FAFC' }}>
          Describe it. It&apos;s done.
        </h1>
        <div style={{ display: 'flex', flexDirection: 'column', gap: 12, alignItems: 'center', marginTop: 6, maxWidth: 640 }}>
          <a href="/auth/sign-up" style={{ height: 52, padding: '0 24px', borderRadius: 8, background: '#1D4ED8', color: '#fff', fontSize: 16, fontWeight: 500, display: 'inline-flex', alignItems: 'center', gap: 10, boxShadow: '0 12px 30px rgba(29,78,216,.25)' }}>
            Start for free
            <svg width="16" height="16" viewBox="0 0 16 16" fill="none" stroke="currentColor" strokeWidth="1.8">
              <path d="M3 8h10M9 4l4 4-4 4" />
            </svg>
          </a>
          <span style={{ fontSize: 13, color: '#64748B' }}>
            One sentence in. A month of posts, visuals and timing out. You confirm before anything publishes.{' '}
            <button type="button" onClick={() => seek(0)} style={{ font: 'inherit', fontWeight: 500, color: '#1D4ED8', background: 'none', border: 0, padding: 0, cursor: 'pointer' }}>
              Watch again
            </button>
          </span>
        </div>
      </div>
    </section>
  );
}
