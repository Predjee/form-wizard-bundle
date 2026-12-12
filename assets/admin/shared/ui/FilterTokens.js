import React, { useEffect, useRef } from 'react';
import { translate } from 'sulu-admin-bundle/utils';
import Icon from './Icon';
import { focusAfterRemoval } from './components';
import { ensureUiStyles } from './uiStyles';

const h = React.createElement;

/**
 * The active filters of a list, each with a button that names what it removes. After a removal the focus moves to
 * the next filter; when none is left, `onRemove` decides where it goes.
 *
 * @param {{label: string, filters: Array<{id: string, label: string}>, onRemove: function(string)}} props
 */
export default function FilterTokens({ label, filters, onRemove }) {
  ensureUiStyles();
  const list = useRef(null);
  const pendingFocus = useRef(null);

  useEffect(() => {
    if (pendingFocus.current === null || !list.current) {
      return;
    }

    list.current.querySelectorAll('.yh-token__remove')[pendingFocus.current]?.focus();
    pendingFocus.current = null;
  }, [filters]);

  if (filters.length === 0) {
    return null;
  }

  const remove = (index) => {
    pendingFocus.current = focusAfterRemoval(index, filters.length - 1);
    onRemove(filters[index].id);
  };

  return h('ul', { ref: list, className: 'yh-tokens', 'aria-label': label },
    filters.map((filter, index) => h('li', { key: filter.id, className: 'yh-token' },
      h('span', null, filter.label),
      h('button', {
        type: 'button',
        className: 'yh-token__remove',
        'aria-label': translate('yiggle_hive.ui.remove_filter', { filter: filter.label }),
        onClick: () => remove(index),
      }, h(Icon, { name: 'x', size: 14 })))));
}
