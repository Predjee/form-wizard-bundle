import React from 'react';
import { ensureUiStyles } from './uiStyles';

const h = React.createElement;

/** A consequence or hint beside a setting: `info` explains, `attention` asks the editor to act. */
export default function Note({ tone = 'info', id, children }) {
  ensureUiStyles();
  return h('div', { id, role: 'note', className: `yh-note yh-note--${tone}` }, children);
}
