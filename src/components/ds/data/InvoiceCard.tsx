import type { ReactNode } from 'react';

import Badge from '@/components/ds/Badge';
import Card from '@/components/ds/Card';

import styles from './data.module.css';

export interface InvoiceLine {
  label: string;
  /** Mono 12px ink-400 sub line, e.g. "Sep 9 – Oct 9". */
  sub?: string;
  amount: string;
  /** Colour of the amount: default ink-900, credit green, muted ink-400. */
  tone?: 'default' | 'credit' | 'muted';
}

const TONE = { default: undefined, credit: 'var(--success)', muted: 'var(--ink-400)' };

/** Invoice summary card. Prints as-is on Letter/A4. */
export default function InvoiceCard({
  number,
  period,
  status = 'paid',
  lines,
  total,
  paymentMethod,
  downloadHref,
  title = 'Invoice',
}: {
  number: string;
  period: string;
  status?: 'paid' | 'open' | 'failed';
  lines: InvoiceLine[];
  /** Mono 22px. */
  total: string;
  /** Footer left, e.g. "Visa ···· 4242". */
  paymentMethod?: ReactNode;
  downloadHref?: string;
  title?: string;
}) {
  const badge = {
    paid: ['success', 'Paid'],
    open: ['warning', 'Open'],
    failed: ['danger', 'Failed'],
  } as const;
  return (
    <Card padded={false} className={styles.invoice}>
      <div className={styles.invoiceHead}>
        <div>
          <div className={styles.listTitle}>{title}</div>
          <div className={styles.invoiceNum}>
            {number} · {period}
          </div>
        </div>
        <Badge tone={badge[status][0]}>{badge[status][1]}</Badge>
      </div>
      <div className={styles.invoiceLines}>
        {lines.map((l) => (
          <div key={l.label} className={styles.invoiceLine}>
            <span className={styles.invoiceLabel}>
              <span>{l.label}</span>
              {l.sub && <span className={styles.invoiceSub}>{l.sub}</span>}
            </span>
            <span className={styles.mono} style={{ color: TONE[l.tone ?? 'default'] }}>
              {l.amount}
            </span>
          </div>
        ))}
        <div className={styles.invoiceTotal}>
          <b>Total</b>
          <span className={styles.mono}>{total}</span>
        </div>
      </div>
      {(paymentMethod || downloadHref) && (
        <div className={styles.invoiceFoot}>
          <span>{paymentMethod}</span>
          {downloadHref && <a href={downloadHref}>Download PDF</a>}
        </div>
      )}
    </Card>
  );
}
