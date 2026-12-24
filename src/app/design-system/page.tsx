import type { Metadata } from 'next';

import FoundationsShowcase from '@/components/ds/FoundationsShowcase';
import ProductShowcase from '@/components/ds/ProductShowcase';
import CalendarShowcase from '@/components/ds/calendar/CalendarShowcase';
import ChartsShowcase from '@/components/ds/charts/ChartsShowcase';
import ComposerShowcase from '@/components/ds/composer/ComposerShowcase';
import DataShowcase from '@/components/ds/data/DataShowcase';
import FormsShowcase from '@/components/ds/forms/FormsShowcase';
import OverlaysShowcase from '@/components/ds/overlays/OverlaysShowcase';
import PickersShowcase from '@/components/ds/pickers/PickersShowcase';
import styles from '@/components/ds/showcase.module.css';

export const metadata: Metadata = {
  title: 'Design system - PayToSocial',
  robots: { index: false },
};

const FOUNDATIONS = [
  ['#colour', 'Colour'],
  ['#type', 'Typography'],
  ['#space', 'Spacing, radius, shadow'],
  ['#grid', 'Grid'],
];
const COMPONENTS = [
  ['#buttons', 'Buttons'],
  ['#forms', 'Form controls'],
  ['#dropdown', 'Dropdown / combobox'],
  ['#inputs2', 'Radio, slider, code'],
  ['#badges', 'Badges & status'],
  ['#cards', 'Cards & invoice'],
  ['#table', 'Data table'],
  ['#identity', 'Avatars & platforms'],
  ['#feedback', 'Feedback'],
  ['#overlays', 'Overlays'],
  ['#nav', 'Tabs & menus'],
  ['#pickers', 'Pickers & upload'],
  ['#charts', 'Charts & health'],
  ['#calendar', 'Calendar'],
  ['#composer', 'Composer'],
  ['#more', 'Stepper, accordion, tags'],
  ['#marketing', 'Marketing blocks'],
  ['#motion', 'Motion'],
  ['#chrome', 'App chrome'],
  ['#progress', 'Progress & pagination'],
  ['#preview', 'Post previews'],
];

/** Living gallery of the design system: every primitive in every state. */
export default function DesignSystemPage() {
  return (
    <div className={styles.page}>
      <nav className={styles.rail} aria-label="Design system sections">
        <div className={styles.railBrand}>
          <span
            style={{
              width: 28,
              height: 28,
              borderRadius: 8,
              background: 'var(--brand-600)',
              display: 'grid',
              placeItems: 'center',
              color: '#fff',
              fontWeight: 700,
              fontSize: 13,
              letterSpacing: '-.02em',
            }}
          >
            P
          </span>
          <div>
            <div className={styles.railBrandName}>PayToSocial</div>
            <div className={styles.railBrandSub}>Design system v2.0</div>
          </div>
        </div>
        <div className={styles.railGroup}>
          <div className={styles.railLabel}>Foundations</div>
          {FOUNDATIONS.map(([href, label]) => (
            <a key={href} href={href} className={styles.railLink}>
              {label}
            </a>
          ))}
        </div>
        <div className={styles.railGroup}>
          <div className={styles.railLabel}>Components</div>
          {COMPONENTS.map(([href, label]) => (
            <a key={href} href={href} className={styles.railLink}>
              {label}
            </a>
          ))}
        </div>
      </nav>
      <main className={styles.main}>
        <FoundationsShowcase />
        <FormsShowcase />
        <DataShowcase />
        <OverlaysShowcase />
        <PickersShowcase />
        <ChartsShowcase />
        <CalendarShowcase />
        <ComposerShowcase />
        <ProductShowcase />
      </main>
    </div>
  );
}
