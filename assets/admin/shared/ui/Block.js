import React, { useRef } from 'react';
import Icon from './Icon';
import { ensureUiStyles } from './uiStyles';

const h = React.createElement;

let lastId = 0;

/** A sunk section inside a card, named by its small heading. */
export default function Block({ title, level = 3, children }) {
  ensureUiStyles();
  const id = useRef(null);
  if (id.current === null) {
    lastId += 1;
    id.current = `yh-block-${lastId}`;
  }

  return h('section', { className: 'yh-block', 'aria-labelledby': id.current },
    h(`h${level}`, { id: id.current, className: 'yh-block__title' }, h(Icon, { name: 'hex', size: 14 }), title),
    children);
}
