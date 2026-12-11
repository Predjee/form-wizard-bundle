import React from 'react';
import { ensureUiStyles } from './uiStyles';

const h = React.createElement;

const TONES = ['neutral', 'accent', 'warning', 'success', 'danger', 'info'];

/** A short state in words, coloured by tone; the dot repeats the colour, never the meaning. */
export default function Badge({ tone = 'neutral', children }) {
  ensureUiStyles();

  return h('span', { className: `yh-badge yh-badge--${TONES.includes(tone) ? tone : 'neutral'}` }, children);
}
