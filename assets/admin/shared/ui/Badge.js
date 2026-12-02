import React from 'react';
import { color, fontSize, radius, space } from './tokens';

const h = React.createElement;

const base = {
  display: 'inline-flex',
  gap: space.xs,
  alignItems: 'center',
  padding: `0 ${space.s}px`,
  borderRadius: radius.pill,
  fontSize: fontSize.small,
  lineHeight: '20px',
};

const tones = {
  neutral: { ...base, border: `1px solid ${color.border}`, background: color.surface, color: color.muted },
  warning: { ...base, border: `1px solid ${color.warningBorder}`, background: color.warningSurface, color: color.warningText },
};

export default function Badge({ tone = 'neutral', children }) {
  return h('span', { style: tones[tone] ?? tones.neutral }, children);
}
