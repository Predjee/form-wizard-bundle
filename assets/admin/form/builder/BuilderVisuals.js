import React from 'react';
import { Icon } from 'sulu-admin-bundle/components';
import { color } from '../../shared/ui';
import { CATEGORY_TONES } from './builderStyles';

const h = React.createElement;

/** The field type's icon on the colour of its palette group; decorative, the label next to it names the type. */
export function FieldTile({ icon, category }) {
  const tone = CATEGORY_TONES[category] ?? CATEGORY_TONES.advanced;

  return h('span', { className: 'hive-field__tile', 'aria-hidden': true, style: tone }, h(Icon, { name: icon }));
}

// Two stacked cards and a plus: "something goes here".
const illustration = h('svg', { width: 96, height: 72, viewBox: '0 0 96 72', fill: 'none', 'aria-hidden': 'true', focusable: 'false' },
  h('rect', { x: 18, y: 6, width: 60, height: 22, rx: 8, fill: color.sunk }),
  h('rect', { x: 10, y: 18, width: 76, height: 28, rx: 9, fill: color.paper, stroke: color.lineStrong, strokeWidth: 2 }),
  h('rect', { x: 18, y: 26, width: 12, height: 12, rx: 4, fill: color.accentWash }),
  h('path', { d: 'M36 29h28M36 35h18', stroke: color.lineStrong, strokeWidth: 3, strokeLinecap: 'round' }),
  h('circle', { cx: 72, cy: 52, r: 13, fill: color.accent }),
  h('path', { d: 'M72 46v12M66 52h12', stroke: color.ink, strokeWidth: 2.5, strokeLinecap: 'round' }));

/** An empty part of the builder: what is missing and what to do next. */
export function EmptyState({ title, text }) {
  return h('div', { className: 'hive-empty' },
    illustration,
    h('p', { className: 'hive-empty__title' }, title),
    text ? h('p', { className: 'hive-empty__text' }, text) : null);
}
