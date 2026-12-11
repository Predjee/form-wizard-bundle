import React from 'react';
import { ensureUiStyles } from './uiStyles';

const h = React.createElement;

/** A white surface with soft depth that groups one subject. */
export default function Card({ as = 'div', children, ...attributes }) {
  ensureUiStyles();

  return h(as, { ...attributes, className: 'yh-card' }, children);
}
