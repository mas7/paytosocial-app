import { type ComponentType, useState } from 'react';

import { fireEvent, render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';

import { type DialogProps, Drawer, Modal } from '@/components/ds';

const originalShowModal = HTMLDialogElement.prototype.showModal;
const originalClose = HTMLDialogElement.prototype.close;

beforeAll(() => {
  HTMLDialogElement.prototype.showModal = function showModal() {
    this.open = true;
    this.querySelector<HTMLElement>('button')?.focus();
  };
  HTMLDialogElement.prototype.close = function close() {
    this.open = false;
  };
});

afterAll(() => {
  HTMLDialogElement.prototype.showModal = originalShowModal;
  HTMLDialogElement.prototype.close = originalClose;
});

function Harness({
  overlay: Overlay,
  label,
}: {
  overlay: ComponentType<DialogProps>;
  label: string;
}) {
  const [open, setOpen] = useState(false);
  return (
    <>
      <button type="button" onClick={() => setOpen(true)}>
        Open {label}
      </button>
      <Overlay open={open} onClose={() => setOpen(false)} title={`${label} title`}>
        Body
      </Overlay>
    </>
  );
}

describe.each([
  ['modal', Modal],
  ['drawer', Drawer],
] as const)('%s', (label, Overlay) => {
  it('closes on native cancel and restores focus to its opener', async () => {
    render(<Harness overlay={Overlay} label={label} />);
    const opener = screen.getByRole('button', { name: `Open ${label}` });

    await userEvent.click(opener);
    const dialog = screen.getByRole('dialog');
    expect(screen.getByRole('button', { name: 'Close' })).toHaveFocus();

    fireEvent(dialog, new Event('cancel', { cancelable: true }));

    expect(screen.queryByRole('dialog')).not.toBeInTheDocument();
    expect(opener).toHaveFocus();
  });
});
