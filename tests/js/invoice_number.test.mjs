import assert from 'node:assert/strict';
import { test } from 'node:test';
import { invoiceNumber } from '../../assets/admin/ordering/invoiceNumber.js';

// Same cases as InvoiceNumberFormatTest, so the preview shows what the server stores.
test('the number is the prefix, the year and the padded running number', () => {
  assert.equal(invoiceNumber({ prefix: '', withYear: true, digits: 5 }, 1, 2027), '2027-00001');
  assert.equal(invoiceNumber({ prefix: 'INV-', withYear: false, digits: 4 }, 42, 2027), 'INV-0042');
  assert.equal(invoiceNumber({ prefix: 'F/', withYear: true, digits: '3' }, 7, 2026), 'F/2026-007');
});

test('a format the server refuses has no preview', () => {
  assert.equal(invoiceNumber({ prefix: 'a b', withYear: true, digits: 5 }, 1, 2027), null);
  assert.equal(invoiceNumber({ prefix: 'THIRTEEN-CHAR', withYear: true, digits: 5 }, 1, 2027), null);
  assert.equal(invoiceNumber({ prefix: '', withYear: true, digits: 2 }, 1, 2027), null);
  assert.equal(invoiceNumber({ prefix: '', withYear: true, digits: 9 }, 1, 2027), null);
  assert.equal(invoiceNumber({ prefix: '', withYear: true, digits: 'five' }, 1, 2027), null);
});
