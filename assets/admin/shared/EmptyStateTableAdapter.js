import React from 'react';
import { observer } from 'mobx-react';
import { listAdapterRegistry } from 'sulu-admin-bundle/containers';
import { translate } from 'sulu-admin-bundle/utils';
import { Button, Card, EmptyState } from './ui';

const h = React.createElement;

// Sulu registers its table adapter at start-up and does not export the class, so it is looked up when needed.
const table = () => listAdapterRegistry.get('table');

/**
 * Sulu's table, with what is missing and the next step in place of the bare placeholder when the list is empty. The
 * view names both in its adapter options: `empty` and `add` (admin translation keys); `add` only for who may add, and
 * `allClear` for a list where empty is good news.
 */
function EmptyStateTableAdapter(props) {
  const { adapterOptions, data, loading, onItemAdd } = props;
  if (loading || data.length > 0 || typeof adapterOptions?.empty !== 'string') {
    return h(table(), props);
  }

  return h(Card, null,
    h(EmptyState, {
      role: 'status',
      title: translate(adapterOptions.empty),
      text: typeof adapterOptions.next === 'string' ? translate(adapterOptions.next) : null,
      allClear: adapterOptions.allClear === true,
      action: typeof adapterOptions.add === 'string' && onItemAdd
        ? h(Button, { variant: 'primary', icon: 'plus', onClick: () => onItemAdd(undefined) }, translate(adapterOptions.add))
        : null,
    }));
}

const Adapter = observer(EmptyStateTableAdapter);
['LoadingStrategy', 'StructureStrategy', 'icon', 'hasColumnOptions', 'searchable', 'paginatable'].forEach((key) => {
  Object.defineProperty(Adapter, key, { get: () => table()[key] });
});

export default Adapter;
