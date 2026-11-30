import React, { useState } from 'react';
import { Icon, Input } from 'sulu-admin-bundle/components';
import { translate } from 'sulu-admin-bundle/utils';
import { paletteGroups } from './builderState';

/**
 * Grouped, searchable list of the field types an editor can add (ADR 014). Choosing a type calls `onSelect` with
 * its key; Escape calls `onClose`.
 */
export default function FieldPalette({ catalog, onSelect, onClose }) {
  const [query, setQuery] = useState('');
  const groups = paletteGroups(catalog, query);

  const handleKeyDown = (event) => {
    if (event.key === 'Escape') {
      event.stopPropagation();
      onClose();
    }
  };

  return h('div', { role: 'group', 'aria-label': t('add_field'), onKeyDown: handleKeyDown, style: styles.panel },
    h(Input, {
      autoFocus: true,
      icon: 'su-search',
      placeholder: t('search_field_types'),
      value: query,
      valid: true,
      onChange: (value) => setQuery(value ?? ''),
      onClearClick: query === '' ? undefined : () => setQuery(''),
    }),
    groups.length === 0
      ? h('p', { role: 'status', style: styles.empty }, t('no_field_types_found'))
      : groups.map((group) => h('div', { key: group.category, role: 'group', 'aria-labelledby': `fw-palette-${group.category}` },
        h('h4', { id: `fw-palette-${group.category}`, style: styles.groupHeading }, t(`field_category.${group.category}`)),
        h('ul', { style: styles.grid }, group.types.map((type) => h('li', { key: type.key },
          h('button', { type: 'button', onClick: () => onSelect(type.key), style: styles.type },
            h('span', { 'aria-hidden': true, style: styles.typeIcon }, h(Icon, { name: type.icon })),
            h('span', { style: styles.typeTitle }, type.title)),
        ))),
      )),
  );
}

const h = React.createElement;
const t = (key) => translate(`yiggle_form_wizard.form.builder.${key}`);
// Same Sulu admin palette as StepsBuilder.
const styles = {
  panel: { display: 'flex', flexDirection: 'column', gap: 12, padding: 12, borderBottom: '1px solid #e1e1e1', background: '#fafafa' },
  groupHeading: { margin: '0 0 6px', color: '#666', fontSize: 11, fontWeight: 700, letterSpacing: '0.04em', textTransform: 'uppercase' },
  grid: { display: 'grid', gridTemplateColumns: 'repeat(auto-fill, minmax(160px, 1fr))', gap: 6, listStyle: 'none', margin: 0, padding: 0 },
  type: {
    display: 'flex', gap: 8, alignItems: 'center', width: '100%', minHeight: 36, padding: '6px 10px',
    border: '1px solid #e1e1e1', borderRadius: 3, background: '#fff', font: 'inherit', textAlign: 'left', cursor: 'pointer',
  },
  typeIcon: { flex: '0 0 auto', color: '#52b6ca' },
  typeTitle: { minWidth: 0, overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap' },
  empty: { margin: 0, padding: '12px 0', color: '#666', textAlign: 'center' },
};
