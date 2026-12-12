import React from 'react';
import { ICONS } from './icons';

const h = React.createElement;

/** A decorative icon; the control around it carries the accessible name. */
export default function Icon({ name, size = 18 }) {
  const shapes = ICONS[name];
  if (!shapes) {
    throw new Error(`Unknown icon "${name}".`);
  }

  return h('svg', {
    className: 'yh-icon',
    width: size,
    height: size,
    viewBox: '0 0 24 24',
    fill: 'none',
    stroke: 'currentColor',
    strokeWidth: 2,
    strokeLinecap: 'round',
    strokeLinejoin: 'round',
    'aria-hidden': 'true',
    focusable: 'false',
  }, shapes.map(([tag, attributes], index) => h(tag, { key: index, ...attributes })));
}
