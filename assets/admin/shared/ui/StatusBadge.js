import React from 'react';
import { translate } from 'sulu-admin-bundle/utils';
import Badge from './Badge';
import { badgeOf } from './statusBadges';

const h = React.createElement;

/** In the words and colour every screen uses. */
export default function StatusBadge({ kind, status }) {
  const { tone, labelKey } = badgeOf(kind, status);

  return h(Badge, { tone }, translate(labelKey));
}
