import React from 'react';
import { colorIndexOf, initialsOf } from './components';
import { avatarColors } from './tokens';
import { ensureUiStyles } from './uiStyles';

const h = React.createElement;

/**
 * Initials on a colour of their own, beside the name it stands for; hidden from screen readers, which read the name.
 * `colorKey` (an e-mail address, an id) keeps the colour when the name is spelled differently.
 */
export default function Avatar({ name, colorKey = name, small = false }) {
  ensureUiStyles();
  const tone = colorIndexOf(colorKey, avatarColors.length);

  return h('span', {
    className: ['yh-avatar', `yh-avatar--tone-${tone}`, small && 'yh-avatar--small'].filter(Boolean).join(' '),
    'aria-hidden': 'true',
  }, initialsOf(name));
}
