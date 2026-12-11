import React from 'react';
import { ensureUiStyles } from './uiStyles';

const h = React.createElement;

/**
 * An on/off setting as a WAI-ARIA switch. The label is a separate element, named by `labelId`, so the text can carry
 * help below it; clicking the label toggles too.
 */
export default function Switch({ id, checked, disabled = false, labelId, describedBy, onChange }) {
  ensureUiStyles();
  return h('button', {
    id,
    type: 'button',
    role: 'switch',
    className: 'yh-switch',
    'aria-checked': checked ? 'true' : 'false',
    'aria-labelledby': labelId,
    'aria-describedby': describedBy,
    disabled,
    onClick: () => onChange(!checked),
  });
}
