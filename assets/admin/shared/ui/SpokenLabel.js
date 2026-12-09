import React from 'react';

const h = React.createElement;

const hidden = { position: 'absolute', width: 1, height: 1, overflow: 'hidden', clip: 'rect(0 0 0 0)', whiteSpace: 'nowrap' };

/**
 * A short visible text with a fuller one for screen readers, for Sulu components that take no aria-label
 * (a *Remove* button that names what it removes).
 */
export default function SpokenLabel({ visible, spoken }) {
  return h(React.Fragment, null,
    h('span', { 'aria-hidden': 'true' }, visible),
    h('span', { style: hidden }, spoken));
}
