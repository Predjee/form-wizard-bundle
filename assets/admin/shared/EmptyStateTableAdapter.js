import React from 'react';
import { observer } from 'mobx-react';
import { listAdapterRegistry } from 'sulu-admin-bundle/containers';
import { translate } from 'sulu-admin-bundle/utils';
import { color, fontSize, radius, space } from './ui';

const h = React.createElement;

// Sulu registers its table adapter at start-up and does not export the class, so it is looked up when needed.
const table = () => listAdapterRegistry.get('table');

const styles = {
  empty: {
    display: 'grid',
    gap: space.m,
    justifyItems: 'start',
    padding: space.xl,
    border: `1px solid ${color.border}`,
    borderRadius: radius.control,
    background: color.surface,
    color: color.muted,
    fontSize: fontSize.body,
  },
  button: {
    padding: `${space.s}px ${space.l}px`,
    border: 0,
    borderRadius: radius.control,
    background: color.accent,
    color: color.surface,
    fontSize: fontSize.body,
    fontWeight: 700,
    cursor: 'pointer',
  },
};

/**
 * Sulu's table, with a sentence and an *Add* button in place of the bare placeholder when the list is empty. The
 * view names both in its adapter options: `empty` and `add` (admin translation keys); `add` only for who may add.
 */
function EmptyStateTableAdapter(props) {
  const { adapterOptions, data, loading, onItemAdd } = props;
  if (loading || data.length > 0 || typeof adapterOptions?.empty !== 'string') {
    return h(table(), props);
  }

  return h('div', { style: styles.empty, role: 'status' },
    h('p', { style: { margin: 0 } }, translate(adapterOptions.empty)),
    typeof adapterOptions.add === 'string' && onItemAdd
      ? h('button', { type: 'button', style: styles.button, onClick: () => onItemAdd(undefined) }, translate(adapterOptions.add))
      : null);
}

const Adapter = observer(EmptyStateTableAdapter);
['LoadingStrategy', 'StructureStrategy', 'icon', 'hasColumnOptions', 'searchable', 'paginatable'].forEach((key) => {
  Object.defineProperty(Adapter, key, { get: () => table()[key] });
});

export default Adapter;
