import { fireEvent, render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';

import { Dropdown } from '@/components/ds';

const PANEL_H = 160;
let anchor = { top: 100, bottom: 136, left: 300, right: 580 };

function rect(top: number, left: number, width: number, height: number): DOMRect {
  return { top, left, width, height, bottom: top + height, right: left + width, x: left, y: top, toJSON: () => ({}) } as DOMRect;
}

beforeAll(() => {
  Element.prototype.scrollIntoView = jest.fn();
});

beforeEach(() => {
  anchor = { top: 100, bottom: 136, left: 300, right: 580 };
  Object.defineProperty(window, 'innerWidth', { configurable: true, value: 1024 });
  Object.defineProperty(window, 'innerHeight', { configurable: true, value: 768 });
  jest.spyOn(HTMLElement.prototype, 'getBoundingClientRect').mockImplementation(function (this: HTMLElement) {
    if (this.querySelector('[role=listbox]')) return rect(0, 0, anchor.right - anchor.left, PANEL_H);
    return rect(anchor.top, anchor.left, anchor.right - anchor.left, anchor.bottom - anchor.top);
  });
});

afterEach(() => jest.restoreAllMocks());

function renderDropdown({ searchable, onChange = jest.fn() }: { searchable?: boolean; onChange?: (v: string) => void } = {}) {
  render(
    <>
      <div data-testid="card" style={{ overflow: 'hidden' }}>
        <Dropdown
          searchable={searchable}
          placeholder="Choose a Page"
          items={[
            { value: 'a', label: 'Acme Page' },
            { value: 'b', label: 'Beta Page' },
          ]}
          onChange={onChange}
        />
      </div>
      <button type="button">After</button>
    </>,
  );
  return { trigger: screen.getByRole('combobox'), onChange };
}

const panelOf = () => screen.getByRole('listbox').parentElement as HTMLElement;

describe('Dropdown', () => {
  it('renders the open panel outside clipping ancestors, under the trigger at its width', async () => {
    await userEvent.click(renderDropdown().trigger);

    expect(screen.getByTestId('card')).not.toContainElement(screen.getByRole('listbox'));
    expect(panelOf()).toHaveStyle({ position: 'fixed', top: '142px', left: '300px', minWidth: '280px' });
  });

  it('opens upward when there is no room below', async () => {
    anchor = { top: 700, bottom: 736, left: 300, right: 580 };
    await userEvent.click(renderDropdown().trigger);
    expect(panelOf()).toHaveStyle({ top: `${700 - 6 - PANEL_H}px` });
  });

  it('picks an option with a click and closes', async () => {
    const { trigger, onChange } = renderDropdown();
    await userEvent.click(trigger);
    await userEvent.click(screen.getByRole('option', { name: 'Beta Page' }));

    expect(onChange).toHaveBeenCalledWith('b');
    expect(screen.queryByRole('listbox')).not.toBeInTheDocument();
    expect(trigger).toHaveFocus();
  });

  it('stays open while searching inside the panel and closes on an outside click', async () => {
    const { trigger } = renderDropdown({ searchable: true });
    await userEvent.click(trigger);

    await userEvent.type(screen.getByPlaceholderText('Search…'), 'acme');
    expect(screen.getAllByRole('option')).toHaveLength(1);

    fireEvent.mouseDown(document.body);
    expect(screen.queryByRole('listbox')).not.toBeInTheDocument();
  });

  // user-event moves Tab on from the removed input; browsers move on from the refocused trigger instead.
  it('closes on Tab from the search box and hands focus back to the trigger without blocking Tab', async () => {
    const { trigger } = renderDropdown({ searchable: true });
    await userEvent.click(trigger);
    const notPrevented = fireEvent.keyDown(screen.getByPlaceholderText('Search…'), { key: 'Tab' });

    expect(notPrevented).toBe(true);
    expect(screen.queryByRole('listbox')).not.toBeInTheDocument();
    expect(trigger).toHaveFocus();
  });

  it('renders inside an open dialog so the panel stays interactive there', async () => {
    render(
      <dialog open>
        <Dropdown items={[{ value: 'a', label: 'Acme Page' }]} />
      </dialog>,
    );
    await userEvent.click(screen.getByRole('combobox'));
    expect(screen.getByRole('dialog')).toContainElement(screen.getByRole('listbox'));
  });
});
