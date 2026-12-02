import React from 'react';
import { space } from './tokens';

const h = React.createElement;

const style = { display: 'flex', flexWrap: 'wrap', gap: space.s, alignItems: 'center' };

/** One sentence of dropdowns ("Show this field if [field] [is] [value]"); parts wrap below each other when narrow. */
export default function SentenceRow({ children }) {
  return h('div', { style }, children);
}
