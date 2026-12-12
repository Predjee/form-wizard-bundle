import React from 'react';
import { translate } from 'sulu-admin-bundle/utils';
import Button from '../ui/Button';
import Icon from '../ui/Icon';

const h = React.createElement;
const t = (key, parameters) => translate(`yiggle_hive.settings.${key}`, parameters);

/**
 * What is unsaved and the two ways out of it, kept in view at the bottom of the document. Right after a save the
 * status briefly shows a tick.
 */
export default function SaveBar({ state, changedCount, saving, justSaved, onSave, onUndo }) {
  const dirty = changedCount > 0;

  return h('div', {
    className: 'yh-savebar',
    role: 'region',
    'aria-label': t('save_bar'),
    'data-dirty': dirty ? 'true' : 'false',
    'data-saved': justSaved && !dirty ? 'true' : 'false',
  },
  h('p', { className: 'yh-savebar__status', role: 'status', 'aria-live': 'polite' },
    justSaved && !dirty ? h('span', { className: 'yh-savebar__tick' }, h(Icon, { name: 'check', size: 14 })) : null,
    translate(state.key, state.parameters)),
  h('div', { className: 'yh-savebar__actions' },
    dirty && !saving ? h(Button, { variant: 'secondary', onClick: onUndo }, t('undo')) : null,
    h(Button, {
      variant: 'primary',
      icon: saving ? null : 'check',
      disabled: !dirty || saving,
      'aria-busy': saving ? 'true' : undefined,
      onClick: onSave,
    }, translate('sulu_admin.save'))));
}
