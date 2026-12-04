import assert from 'node:assert/strict';
import { test } from 'node:test';
import { decimalString, formatMoney } from '../../assets/admin/shared/ui/money.js';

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
