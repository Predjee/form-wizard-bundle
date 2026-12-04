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
  success: { ...base, border: `1px solid ${color.successBorder}`, background: color.successSurface, color: color.successText },
  danger: { ...base, border: `1px solid ${color.dangerBorder}`, background: color.dangerSurface, color: color.dangerText },
};

export default function Badge({ tone = 'neutral', children }) {
  return h('span', { style: tones[tone] ?? tones.neutral }, children);
}
