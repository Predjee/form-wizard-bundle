import React, { useEffect, useState } from 'react';
import { translate } from 'sulu-admin-bundle/utils';
import Icon from './Icon';
import { visuallyHidden } from './tokens';
import { ensureUiStyles } from './uiStyles';

const h = React.createElement;

const CONFIRM_MS = 2000;

/** A short code people read out or paste, such as a reference, with a button that copies it. */
export default function CopyChip({ text }) {
  ensureUiStyles();
  const [copied, setCopied] = useState(false);

  useEffect(() => {
    if (!copied) {
      return undefined;
    }
    const timer = setTimeout(() => setCopied(false), CONFIRM_MS);

    return () => clearTimeout(timer);
  }, [copied]);

  const copy = () => {
    navigator.clipboard?.writeText(text).then(() => setCopied(true), () => {});
  };

  return h('span', { className: 'yh-copy' },
    h('span', null, text),
    h('button', { type: 'button', className: 'yh-copy__button', 'aria-label': translate('yiggle_hive.ui.copy', { value: text }), onClick: copy },
      h(Icon, { name: copied ? 'check' : 'copy', size: 14 })),
    h('span', { role: 'status', style: visuallyHidden }, copied ? translate('yiggle_hive.ui.copied') : ''));
}
