import React from 'react';
import { color, radius, space } from './tokens';

const h = React.createElement;

const style = { border: `1px solid ${color.border}`, borderRadius: radius.control, background: color.surfaceSubtle, padding: space.m };

export default function Card({ children }) {
  return h('div', { style }, children);
}
