import React from 'react';
import { color } from './tokens';
import { ensureUiStyles } from './uiStyles';

const h = React.createElement;

// Two stacked cards and a plus: "something goes here".
const illustration = h('svg', { width: 96, height: 72, viewBox: '0 0 96 72', fill: 'none', 'aria-hidden': 'true', focusable: 'false' },
  h('rect', { x: 18, y: 6, width: 60, height: 22, rx: 8, fill: color.sunk }),
  h('rect', { x: 10, y: 18, width: 76, height: 28, rx: 9, fill: color.paper, stroke: color.lineStrong, strokeWidth: 2 }),
  h('rect', { x: 18, y: 26, width: 12, height: 12, rx: 4, fill: color.accentWash }),
  h('path', { d: 'M36 29h28M36 35h18', stroke: color.lineStrong, strokeWidth: 3, strokeLinecap: 'round' }),
  h('circle', { cx: 72, cy: 52, r: 13, fill: color.accent }),
  h('path', { d: 'M72 46v12M66 52h12', stroke: color.ink, strokeWidth: 2.5, strokeLinecap: 'round' }));

/** Something with nothing in it yet: what is missing, what to do next and, for who may, the button that does it. */
export default function EmptyState({ title, text = null, action = null, ...attributes }) {
  ensureUiStyles();

  return h('div', { ...attributes, className: 'yh-empty' },
    illustration,
    h('p', { className: 'yh-empty__title' }, title),
    text ? h('p', { className: 'yh-empty__text' }, text) : null,
    action ? h('div', { className: 'yh-empty__action' }, action) : null);
}
