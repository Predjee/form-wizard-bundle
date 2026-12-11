import React from 'react';
import Icon from './Icon';
import { ensureUiStyles } from './uiStyles';

const h = React.createElement;

const TONES = ['neutral', 'accent', 'warning', 'success', 'danger', 'info'];

/** A short state in words, coloured by tone; a dot or an icon repeats the colour, never the meaning. */
export default function Badge({ tone = 'neutral', icon = null, children }) {
  ensureUiStyles();
  const toneClass = `yh-badge--${TONES.includes(tone) ? tone : 'neutral'}`;

  return h('span', { className: `yh-badge ${toneClass}${icon ? ' yh-badge--icon' : ''}` },
    icon ? h(Icon, { name: icon, size: 14 }) : null,
    children);
}
