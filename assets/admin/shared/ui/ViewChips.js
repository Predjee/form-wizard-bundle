import React from 'react';
import { countText } from './components';
import { ensureUiStyles } from './uiStyles';

const h = React.createElement;

/**
 * The views of a list, one of them active, each with an optional count.
 *
 * @param {{label: string, views: Array<{id: string, label: string, count?: number}>, active: string, onSelect: function(string)}} props
 */
export default function ViewChips({ label, views, active, onSelect }) {
  ensureUiStyles();

  return h('div', { role: 'group', 'aria-label': label, className: 'yh-chips' },
    views.map((view) => {
      const count = countText(view.count);

      return h('button', {
        key: view.id,
        type: 'button',
        className: 'yh-chip',
        'aria-pressed': view.id === active ? 'true' : 'false',
        onClick: () => onSelect(view.id),
      },
      h('span', null, view.label),
      count === null ? null : h('span', { className: 'yh-chip__count' }, count));
    }));
}
