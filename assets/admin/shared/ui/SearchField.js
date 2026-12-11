import React, { useRef } from 'react';
import { translate } from 'sulu-admin-bundle/utils';
import Button from './Button';
import Icon from './Icon';
import { visuallyHidden } from './tokens';
import { ensureUiStyles } from './uiStyles';

const h = React.createElement;

/**
 * A rounded search field; the label is read by screen readers and shown on hover, so a short placeholder can stand in
 * for it. The clear button appears once there is text and hands focus back to the field, as it disappears itself.
 */
export default function SearchField({ id, label, value, onChange, placeholder = label, autoFocus = false }) {
  ensureUiStyles();
  const input = useRef(null);
  const clear = () => {
    onChange('');
    input.current?.focus();
  };

  return h('div', { className: 'yh-search', role: 'search' },
    h('label', { htmlFor: id, style: visuallyHidden }, label),
    h(Icon, { name: 'search', size: 18 }),
    h('input', {
      id,
      ref: input,
      type: 'search',
      className: 'yh-search__input',
      value,
      placeholder,
      title: label,
      autoComplete: 'off',
      autoFocus,
      onChange: (event) => onChange(event.target.value),
    }),
    value !== ''
      ? h(Button, { variant: 'ghost', small: true, iconOnly: true, icon: 'x', onClick: clear }, translate('yiggle_hive.ui.clear_search'))
      : null);
}
