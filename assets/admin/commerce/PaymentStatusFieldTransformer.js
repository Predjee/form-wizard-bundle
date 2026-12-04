import React from 'react';
import { StatusBadge } from '../shared/ui';

const h = React.createElement;

/** Submissions list cell: the latest payment as a status badge, empty when no payment was started. */
export default class PaymentStatusFieldTransformer {
  transform(value) {
    return typeof value === 'string' && value !== '' ? h(StatusBadge, { kind: 'payment', status: value }) : null;
  }
}
