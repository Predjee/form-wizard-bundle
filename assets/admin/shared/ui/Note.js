import React from 'react';

const h = React.createElement;

/** A consequence or hint beside a setting: `info` explains, `attention` asks the editor to act. */
export default function Note({ tone = 'info', id, children }) {
  return h('div', { id, role: 'note', className: `yh-note yh-note--${tone}` }, children);
}
