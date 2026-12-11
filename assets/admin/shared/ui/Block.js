import React, { useRef } from 'react';
import Icon from './Icon';
import { ensureUiStyles } from './uiStyles';

const h = React.createElement;

let lastId = 0;

/** A sunk section inside a card, named by its small heading; `aside` sits beside the heading, `wide` spans a grid. */
export default function Block({ title, level = 3, aside = null, wide = false, children }) {
  ensureUiStyles();
  const id = useRef(null);
  if (id.current === null) {
    lastId += 1;
    id.current = `yh-block-${lastId}`;
  }

  const heading = h(`h${level}`, { id: id.current, className: 'yh-block__title' }, h(Icon, { name: 'hex', size: 14 }), title);

  return h('section', { className: wide ? 'yh-block yh-block--wide' : 'yh-block', 'aria-labelledby': id.current },
    aside === null ? heading : h('div', { className: 'yh-block__head' }, heading, aside),
    children);
}
