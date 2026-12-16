import React from 'react';
import Icon from './Icon';
import { buttonClassName } from './components';
import { visuallyHidden } from './tokens';
import { ensureUiStyles } from './uiStyles';

const h = React.createElement;

/**
 * `primary` for the one main action of a screen, `accent` for a call to act. An `iconOnly` button keeps its text for
 * screen readers. Whether a `loading` button may be pressed is up to `disabled`.
 */
const Button = React.forwardRef(function Button(
  { variant = 'secondary', small = false, iconOnly = false, loading = false, icon, type = 'button', children, ...attributes },
  ref,
) {
  ensureUiStyles();

  return h('button', { ...attributes, ref, type, 'aria-busy': loading ? 'true' : undefined, className: buttonClassName({ variant, small, iconOnly, loading }) },
    loading ? h('span', { className: 'yh-btn__spinner', 'aria-hidden': 'true' }) : null,
    icon && !loading ? h(Icon, { name: icon, size: small ? 16 : 18 }) : null,
    iconOnly ? h('span', { style: visuallyHidden }, children) : children);
});

export default Button;
