import React from 'react';
import { ensureUiStyles } from './uiStyles';

const h = React.createElement;

export default function Card({ as = 'div', children, ...attributes }) {
  ensureUiStyles();

  return h(as, { ...attributes, className: 'yh-card' }, children);
}
