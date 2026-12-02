import React from 'react';

const h = React.createElement;
const style = { minWidth: 0, margin: 0, padding: 0, border: 0 };

// A disabled fieldset disables every control of the nested Sulu fields at once.
export const readOnlyGroup = (readOnly, ...children) => (readOnly
  ? h('fieldset', { disabled: true, style }, ...children)
  : h(React.Fragment, null, ...children));
