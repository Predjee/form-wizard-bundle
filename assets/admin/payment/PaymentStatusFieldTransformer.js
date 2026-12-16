import React from 'react';
import { StatusBadge } from '../shared/ui';

const h = React.createElement;

export default class PaymentStatusFieldTransformer {
  transform(value) {
    return typeof value === 'string' && value !== '' ? h(StatusBadge, { kind: 'payment', status: value }) : null;
  }
}
