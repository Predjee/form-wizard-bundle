import assert from 'node:assert/strict';
import { test } from 'node:test';
import {
  amountText, currencyAffix, decimalString, formatDecimalMoney, formatMoney, parseAmount,
} from '../../assets/admin/shared/ui/money.js';

// Intl separates the symbol with a no-break space; compare on plain spaces.
const plain = (value) => value?.replace(/[  ]/g, ' ');

test('the exact decimal is built from integer minor units', () => {
  assert.equal(decimalString(4500, 2), '45.00');
  assert.equal(decimalString(5, 2), '0.05');
  assert.equal(decimalString(-5, 2), '-0.05');
  assert.equal(decimalString(0, 2), '0.00');
  assert.equal(decimalString(1234, 0), '1234');
  assert.equal(decimalString(12345, 3), '12.345');
});

test('amounts follow the locale and currency the server gives', () => {
  assert.equal(plain(formatMoney(4500, 'EUR', 'nl-NL')), '€ 45,00');
  assert.equal(plain(formatMoney(123456789, 'EUR', 'nl-NL')), '€ 1.234.567,89');
  assert.equal(plain(formatMoney(4500, 'EUR', 'en-GB')), '€45.00');
  assert.equal(plain(formatMoney(4500, 'USD', 'en-US')), '$45.00');
  assert.equal(plain(formatMoney(-4500, 'EUR', 'nl-NL')), '€ -45,00');
});

test('a currency without cents keeps the whole amount', () => {
  assert.equal(plain(formatMoney(4500, 'JPY', 'en-US')), '¥4,500');
});

test('large amounts keep every cent', () => {
  assert.equal(plain(formatMoney(Number.MAX_SAFE_INTEGER, 'EUR', 'en-GB')), '€90,071,992,547,409.91');
});

test('anything but an integer amount with a currency code is refused', () => {
  for (const amount of [45.5, '4500', null, undefined, Number.NaN, Number.MAX_SAFE_INTEGER + 1]) {
    assert.equal(formatMoney(amount, 'EUR', 'nl-NL'), null);
  }
  assert.equal(formatMoney(4500, 'eur', 'nl-NL'), null);
  assert.equal(formatMoney(4500, '', 'nl-NL'), null);
  assert.equal(formatMoney(4500, 'EUR', 'not a locale!'), null);
});

test('a builder price is formatted exactly in the form currency', () => {
  assert.equal(plain(formatDecimalMoney(2.5, 'EUR', 'nl-NL')), '€ 2,50');
  assert.equal(plain(formatDecimalMoney(1500, 'JPY', 'en-US')), '¥1,500');
  assert.equal(formatDecimalMoney(2.5, 'eur', 'nl-NL'), null);
  assert.equal(formatDecimalMoney(Number.NaN, 'EUR', 'nl-NL'), null);
  assert.equal(formatDecimalMoney('2.50', 'EUR', 'nl-NL'), null);
});

test('an amount input knows where its currency symbol goes and how many decimals it takes', () => {
  assert.deepEqual(currencyAffix('EUR', 'nl-NL'), { symbol: '€', after: false, digits: 2 });
  assert.deepEqual(currencyAffix('EUR', 'de-DE'), { symbol: '€', after: true, digits: 2 });
  assert.deepEqual(currencyAffix('JPY', 'en-US'), { symbol: '¥', after: false, digits: 0 });
  assert.equal(currencyAffix(undefined, 'nl-NL'), null);
});

test('a typed amount accepts a comma or a dot as decimal mark', () => {
  assert.equal(parseAmount('2,50'), 2.5);
  assert.equal(parseAmount('2.50'), 2.5);
  assert.equal(parseAmount('1.250,50'), 1250.5);
  assert.equal(parseAmount('1,250.50'), 1250.5);
  assert.equal(parseAmount(' 3 '), 3);
  assert.equal(parseAmount(',5'), 0.5);
  assert.equal(parseAmount(''), undefined);
  assert.equal(parseAmount('abc'), null);
  assert.equal(parseAmount('2,5x'), null);
});

test('a stored amount reads in the input with the decimals of the currency', () => {
  assert.equal(amountText(2.5, 'nl-NL', 2), '2,50');
  assert.equal(amountText(1250.5, 'en-GB', 2), '1250.50');
  assert.equal(amountText(1500, 'en-US', 0), '1500');
  assert.equal(amountText(undefined, 'nl-NL', 2), '');
});
