import React from 'react';
import Switch from './Switch';
import { ensureUiStyles } from './uiStyles';

const h = React.createElement;

/** Clicking the label toggles too. */
export default function SwitchRow({ id, label, checked, disabled = false, describedBy, onChange }) {
  ensureUiStyles();
  const labelId = `${id}-label`;

  return h('div', { className: 'yh-toggle-row' },
    h('span', { id: labelId, className: 'yh-toggle-row__label', onClick: () => !disabled && onChange(!checked) }, label),
    h(Switch, { id, checked, disabled, labelId, describedBy, onChange }));
}
