import React from 'react';
import Icon from './Icon';
import { buttonClassName } from './components';
import { visuallyHidden } from './tokens';
import { ensureUiStyles } from './uiStyles';

const h = React.createElement;

/**
 * A pill-shaped button: `primary` for the one main action of a screen, `accent` for a call to act, `secondary` and
 * `ghost` for the rest. An `iconOnly` button keeps its text for screen readers.
 */
const Button = React.forwardRef(function Button(
  { variant = 'secondary', small = false, iconOnly = false, icon, type = 'button', children, ...attributes },
  ref,
) {
  ensureUiStyles();

  return h('button', { ...attributes, ref, type, className: buttonClassName({ variant, small, iconOnly }) },
    icon ? h(Icon, { name: icon, size: small ? 16 : 18 }) : null,
    iconOnly ? h('span', { style: visuallyHidden }, children) : children);
});

export default Button;
