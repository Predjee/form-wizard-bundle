import React from 'react';
import { translate } from 'sulu-admin-bundle/utils';

const h = React.createElement;
const t = (key, parameters) => translate(`yiggle_hive.settings.${key}`, parameters);

const MARKS = { changed: 'mark_changed', error: 'mark_error', attention: 'mark_attention' };

// A sentence that cannot be formatted (a parameter missing while the editor types) leaves the entry without one.
function summaryText(summary) {
  try {
    return summary ? translate(summary.key, summary.parameters) : null;
  } catch {
    return null;
  }
}

function Entry({ entry, current, onJump }) {
  const summary = summaryText(entry.summary);

  return h('li', null,
    h('a', {
      href: `#${entry.id}`,
      'aria-current': current ? 'true' : 'false',
      onClick: (event) => {
        event.preventDefault();
        onJump(entry.id);
      },
    },
    h('span', { className: 'yh-index__name' },
      entry.title,
      entry.mark ? h('span', { className: `yh-index__mark yh-index__mark--${entry.mark}` }, t(MARKS[entry.mark])) : null),
    summary ? h('span', { className: 'yh-index__summary' }, summary) : null));
}

/**
 * The sections of the document with the sentence each one stands at, the section in view and what needs a look.
 * Technical sections are listed apart, under *For administrators*.
 */
export default function SettingsIndex({ entries, current, onJump }) {
  const main = entries.filter((entry) => !entry.technical);
  const technical = entries.filter((entry) => entry.technical);
  const list = (items) => h('ol', null, items.map((entry) => h(Entry, { key: entry.id, entry, current: entry.id === current, onJump })));

  return h('nav', { className: 'yh-index', 'aria-label': t('index_label') },
    list(main),
    technical.length > 0 ? h('p', { className: 'yh-index__group' }, t('technical')) : null,
    technical.length > 0 ? list(technical) : null);
}
