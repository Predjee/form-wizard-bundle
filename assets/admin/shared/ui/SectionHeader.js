import React from 'react';
import { color, fontSize, space } from './tokens';

const h = React.createElement;

const styles = {
  heading: { margin: `0 0 ${space.m}px`, color: color.muted, fontSize: fontSize.small, fontWeight: 700 },
  headingWithHelp: { margin: `0 0 ${space.xs}px`, color: color.muted, fontSize: fontSize.small, fontWeight: 700 },
  help: { margin: `0 0 ${space.m}px`, color: color.muted, fontSize: fontSize.small },
};

/** `id` labels the surrounding section. */
export default function SectionHeader({ id, title, help }) {
  if (!help) {
    return h('h4', { id, style: styles.heading }, title);
  }

  return h(React.Fragment, null,
    h('h4', { id, style: styles.headingWithHelp }, title),
    h('p', { style: styles.help }, help));
}
