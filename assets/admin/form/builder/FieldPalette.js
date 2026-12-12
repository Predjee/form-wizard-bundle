import React, { useState } from 'react';
import { translate } from 'sulu-admin-bundle/utils';
import { SearchField } from '../../shared/ui';
import { paletteGroups } from './builderState';
import { FieldTile } from './BuilderVisuals';

const h = React.createElement;
const t = (key) => translate(`yiggle_hive.form.builder.${key}`);

/**
 * Grouped, searchable list of the field types an editor can add. Choosing a type calls `onSelect` with
 * its key; Escape calls `onClose`. `id` prefixes the element ids, so two open palettes do not share one.
 */
export default function FieldPalette({ id, catalog, onSelect, onClose, nested = false }) {
  const [query, setQuery] = useState('');
  const groups = paletteGroups(catalog, query);

  const handleKeyDown = (event) => {
    if (event.key === 'Escape') {
      event.preventDefault();
      event.stopPropagation();
      onClose();
    }
  };

  return h('div', {
    id,
    role: 'group',
    'aria-label': t('add_field'),
    className: nested ? 'hive-palette hive-palette--row' : 'hive-palette',
    onKeyDown: handleKeyDown,
  },
  h(SearchField, { id: `${id}-search`, label: t('search_field_types'), value: query, onChange: setQuery, autoFocus: true }),
  groups.length === 0
    ? h('p', { role: 'status', className: 'hive-palette__empty' }, t('no_field_types_found'))
    : groups.map((group) => h('div', { key: group.category, role: 'group', 'aria-labelledby': `${id}-${group.category}`, className: 'hive-palette__group' },
      h('h4', { id: `${id}-${group.category}`, className: 'hive-palette__heading' }, t(`field_category.${group.category}`)),
      h('ul', { className: 'hive-palette__grid' }, group.types.map((type) => h('li', { key: type.key },
        h('button', { type: 'button', className: 'hive-palette__type', onClick: () => onSelect(type.key) },
          h(FieldTile, { icon: type.icon, category: type.category }),
          h('span', { className: 'hive-palette__title' }, type.title)),
      ))),
    )),
  );
}
