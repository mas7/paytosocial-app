import fs from 'node:fs';
import path from 'node:path';

describe('design-system foundations', () => {
  beforeAll(() => {
    const css = fs.readFileSync(path.join(process.cwd(), 'src/styles/tokens.css'), 'utf8');
    const style = document.createElement('style');
    style.textContent = css;
    document.head.append(style);
  });

  it('exposes the canonical palette and motion values through the CSSOM', () => {
    const styles = getComputedStyle(document.documentElement);

    expect(styles.getPropertyValue('--brand-600').trim()).toBe('#1d4ed8');
    expect(styles.getPropertyValue('--ink-900').trim()).toBe('#0f172a');
    expect(styles.getPropertyValue('--canvas-50').trim()).toBe('#f8fafc');
    expect(styles.getPropertyValue('--radius-md').trim()).toBe('6px');
    expect(styles.getPropertyValue('--motion-fast').trim()).toBe('120ms');
    expect(styles.getPropertyValue('--motion-overlay').trim()).toBe('200ms');
  });
});
