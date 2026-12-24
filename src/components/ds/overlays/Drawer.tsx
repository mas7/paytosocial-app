'use client';

import Dialog, { type DialogProps } from './Dialog';

/** Right-side drawer (`slideInRight .2s`), full height, same scrim and close behaviour as Modal. */
export default function Drawer({
  width = 420,
  ...props
}: DialogProps & {
  /** Panel width in px. */
  width?: number;
  /** Only `right` is implemented. */
  side?: 'right';
}) {
  return <Dialog {...props} variant="drawer" style={{ width }} />;
}
