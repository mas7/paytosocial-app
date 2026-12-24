import { fireEvent, render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';

import { Menu } from '@/components/ds';

const MENU_W = 220;
const MENU_H = 120;
let anchor = { top: 100, bottom: 130, left: 300, right: 330 };

function rect(top: number, left: number, width: number, height: number): DOMRect {
  return { top, left, width, height, bottom: top + height, right: left + width, x: left, y: top, toJSON: () => ({}) } as DOMRect;
}

beforeEach(() => {
  anchor = { top: 100, bottom: 130, left: 300, right: 330 };
  Object.defineProperty(window, 'innerWidth', { configurable: true, value: 1024 });
  Object.defineProperty(window, 'innerHeight', { configurable: true, value: 768 });
  jest.spyOn(HTMLElement.prototype, 'getBoundingClientRect').mockImplementation(function (this: HTMLElement) {
    if (this.getAttribute('role') === 'menu') return rect(0, 0, MENU_W, MENU_H);
    return rect(anchor.top, anchor.left, anchor.right - anchor.left, anchor.bottom - anchor.top);
  });
});

afterEach(() => jest.restoreAllMocks());

function renderMenu({ align, onSelect = jest.fn() }: { align?: 'left' | 'right'; onSelect?: () => void } = {}) {
  render(
    <>
      <div data-testid="card" style={{ overflow: 'hidden' }}>
        <Menu
          align={align}
          items={[{ label: 'Refresh connection', onSelect }, 'separator', { label: 'Disconnect', destructive: true, onSelect: jest.fn() }]}
          trigger={<button type="button">More</button>}
        />
      </div>
      <button type="button">After</button>
    </>,
  );
  return { trigger: screen.getByRole('button', { name: 'More' }), onSelect };
}

describe('Menu', () => {
  it('renders the open menu outside clipping ancestors', async () => {
    const { trigger } = renderMenu();
    await userEvent.click(trigger);

    const menu = screen.getByRole('menu');
    expect(screen.getByTestId('card')).not.toContainElement(menu);
    expect(menu).toHaveStyle({ position: 'fixed' });
  });

  it('sits under the trigger, aligned to its right edge by default', async () => {
    await userEvent.click(renderMenu().trigger);
    expect(screen.getByRole('menu')).toHaveStyle({ top: '134px', left: `${330 - MENU_W}px` });
  });

  it('aligns to the trigger left edge when align is left', async () => {
    await userEvent.click(renderMenu({ align: 'left' }).trigger);
    expect(screen.getByRole('menu')).toHaveStyle({ top: '134px', left: '300px' });
  });

  it('opens upward when there is no room below', async () => {
    anchor = { top: 700, bottom: 730, left: 300, right: 330 };
    await userEvent.click(renderMenu().trigger);
    expect(screen.getByRole('menu')).toHaveStyle({ top: `${700 - 4 - MENU_H}px` });
  });

  it('stays inside the viewport horizontally', async () => {
    anchor = { top: 100, bottom: 130, left: 10, right: 40 };
    await userEvent.click(renderMenu().trigger);
    expect(screen.getByRole('menu')).toHaveStyle({ left: '8px' });
  });

  it('follows the trigger when the page scrolls', async () => {
    await userEvent.click(renderMenu().trigger);
    anchor = { top: 50, bottom: 80, left: 300, right: 330 };
    fireEvent.scroll(window);
    expect(screen.getByRole('menu')).toHaveStyle({ top: '84px' });
  });

  it('focuses the first item, moves with arrow keys and selects with a click', async () => {
    const { trigger, onSelect } = renderMenu();
    await userEvent.click(trigger);

    const refresh = screen.getByRole('menuitem', { name: 'Refresh connection' });
    expect(refresh).toHaveFocus();
    await userEvent.keyboard('{ArrowDown}');
    expect(screen.getByRole('menuitem', { name: 'Disconnect' })).toHaveFocus();

    await userEvent.click(refresh);
    expect(onSelect).toHaveBeenCalledTimes(1);
    expect(screen.queryByRole('menu')).not.toBeInTheDocument();
  });

  it('stays open when clicking inside the menu and closes on an outside click', async () => {
    const { trigger } = renderMenu();
    await userEvent.click(trigger);

    fireEvent.pointerDown(screen.getByRole('menu'));
    expect(screen.getByRole('menu')).toBeInTheDocument();

    fireEvent.pointerDown(document.body);
    expect(screen.queryByRole('menu')).not.toBeInTheDocument();
  });

  it('closes on Escape and returns focus to the trigger', async () => {
    const { trigger } = renderMenu();
    await userEvent.click(trigger);
    await userEvent.keyboard('{Escape}');

    expect(screen.queryByRole('menu')).not.toBeInTheDocument();
    expect(trigger).toHaveFocus();
  });

  // user-event moves Tab on from the removed item; browsers move on from the refocused trigger instead.
  it('closes on Tab and hands focus back to the trigger without blocking Tab', async () => {
    const { trigger } = renderMenu();
    await userEvent.click(trigger);
    const notPrevented = fireEvent.keyDown(screen.getByRole('menuitem', { name: 'Refresh connection' }), { key: 'Tab' });

    expect(notPrevented).toBe(true);
    expect(screen.queryByRole('menu')).not.toBeInTheDocument();
    expect(trigger).toHaveFocus();
  });

  it('renders inside an open dialog so the menu stays interactive there', async () => {
    render(
      <dialog open>
        <Menu items={[{ label: 'Edit', onSelect: jest.fn() }]} trigger={<button type="button">More</button>} />
      </dialog>,
    );
    await userEvent.click(screen.getByRole('button', { name: 'More' }));
    expect(screen.getByRole('dialog')).toContainElement(screen.getByRole('menu'));
  });
});
