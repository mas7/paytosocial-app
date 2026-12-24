'use client';

import Dialog, { type DialogProps } from './Dialog';

/** Centered modal: 440px, radius 12, shadow lg, 24px padding, title 17/600. Esc / scrim / × close. */
export default function Modal(props: DialogProps) {
  return <Dialog {...props} variant="modal" />;
}
