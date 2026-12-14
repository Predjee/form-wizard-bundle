import React from 'react';
import { translate } from 'sulu-admin-bundle/utils';
import { Badge, StatusBadge } from '../../shared/ui';
import { rowBadge } from './inboxState';

const h = React.createElement;

/** The one badge of a person, the same in the list and in the pane. */
export default function RowBadge({ row, followUp }) {
  const badge = rowBadge(row, followUp);
  if (badge === null) {
    return null;
  }

  switch (badge.kind) {
    case 'payment':
      return h(StatusBadge, { kind: 'payment', status: badge.status });
    case 'extra_payment':
      return h(Badge, { tone: 'danger' }, translate(`yiggle_hive.submission.inbox.${badge.reason}`));
    case 'over_limit':
      return h(Badge, { tone: 'danger' }, translate('yiggle_hive.submission.inbox.over_limit'));
    case 'not_handled':
      return h(Badge, { tone: 'warning' }, translate('yiggle_hive.submission.inbox.not_handled'));
    default:
      return h(Badge, null, badge.label);
  }
}
