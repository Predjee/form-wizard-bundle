import React from 'react';
import { formatMoney } from './money';

const h = React.createElement;

const style = { fontVariantNumeric: 'tabular-nums', whiteSpace: 'nowrap' };

export default function MoneyText({ amount, currency, locale }) {
  return h('span', { style }, formatMoney(amount, currency, locale) ?? '');
}
