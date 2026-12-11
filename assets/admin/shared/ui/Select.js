import React from 'react';
import Icon from './Icon';
import { keyOfValue, selectEntries, valueOfKey } from './selectOptions';
import { ensureUiStyles } from './uiStyles';

const h = React.createElement;

/**
 * A native select in the Hive look: `field` for a setting on its own row, `pill` for a part of a sentence ("Show if
 * [Distance] [is] [10 km]"), as wide as its choice. `items` are options `{value, label, disabled?}` and groups
 * `{label, options}`; values keep their type. Without a matching value the `placeholder` shows. Name it with a
 * `<label for>` or `aria-label`.
 */
export default function Select({
  id, value, items, placeholder, shape = 'field', disabled = false, invalid = false, onChange, onBlur, ...attributes
}) {
  ensureUiStyles();
  const { entries, sections } = selectEntries(items);
  const key = keyOfValue(entries, value);
  const option = (entry) => h('option', { key: entry.key, value: entry.key, disabled: entry.disabled }, entry.label);

  return h('span', { className: `yh-select yh-select--${shape}` },
    h('select', {
      ...attributes,
      id,
      className: 'yh-select__control',
      value: key,
      disabled,
      'aria-invalid': invalid ? 'true' : undefined,
      onChange: (event) => onChange(valueOfKey(entries, event.target.value)),
      onBlur,
    },
    key === '' || placeholder ? h('option', { value: '', disabled: true, hidden: key !== '' }, placeholder ?? '') : null,
    sections.map((section, index) => (Array.isArray(section.options)
      ? h('optgroup', { key: `group-${index}`, label: section.label }, section.options.map(option))
      : option(section)))),
    h(Icon, { name: 'chevronDown', size: shape === 'pill' ? 16 : 18 }));
}
