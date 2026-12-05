import assert from 'node:assert/strict';
import { test } from 'node:test';
import {
  clampQuantity,
  createLatest,
  hasSelection,
  initialSelection,
  Mode,
  newIdempotencyKey,
  previewQuery,
  refundableLines,
  selectedQuantities,
  withQuantity,
} from '../../assets/admin/commerce/refund/refundSelection.js';

const options = {
  lines: [
    { key: 0, label: 'Ticket', quantity: 2, left: 1 },
    { key: 1, label: 'Book', quantity: 1, left: 0 },
    { key: 2, label: 'Lunch', quantity: 3, left: 3 },
    { key: '3', label: 'Raw', quantity: 1, left: 1 },
  ],
};

test('only rows with something left can be chosen', () => {
  assert.deepEqual(refundableLines(options).map((line) => line.label), ['Ticket', 'Lunch']);
  assert.deepEqual(refundableLines(null), []);
});

test('everything that is left posts no quantities, so the server takes what is left', () => {
  const lines = refundableLines(options);

  assert.equal(selectedQuantities(initialSelection(), lines), null);
  assert.equal(hasSelection(initialSelection(), lines), true);
  assert.equal(previewQuery(null), '');
});

test('part of it posts the chosen rows only, capped at what is left', () => {
  const lines = refundableLines(options);
  let selection = { ...initialSelection(), mode: Mode.PART };
  assert.equal(hasSelection(selection, lines), false);

  selection = withQuantity(selection, lines[0], '5');
  selection = withQuantity(selection, lines[1], '2');

  assert.deepEqual(selectedQuantities(selection, lines), { 0: 1, 2: 2 });
  assert.equal(previewQuery(selectedQuantities(selection, lines)), 'quantities%5B0%5D=1&quantities%5B2%5D=2');
  assert.equal(hasSelection(withQuantity(withQuantity(selection, lines[0], 0), lines[1], ''), lines), false);
});

test('a typed quantity becomes a whole number from zero to what is left', () => {
  assert.equal(clampQuantity('2.7', 3), 2);
  assert.equal(clampQuantity('-1', 3), 0);
  assert.equal(clampQuantity('abc', 3), 0);
  assert.equal(clampQuantity(9, 3), 3);
});

test('only the newest preview may set the amount', () => {
  const latest = createLatest();
  const first = latest.next();
  const second = latest.next();

  assert.equal(latest.isLatest(first), false);
  assert.equal(latest.isLatest(second), true);
});

test('the dialog key is 32 hex digits, which the server accepts', () => {
  const key = newIdempotencyKey({ getRandomValues: (bytes) => bytes.fill(171) });

  assert.equal(key, 'ab'.repeat(16));
  assert.match(newIdempotencyKey(), /^[0-9a-f]{32}$/);
  assert.notEqual(newIdempotencyKey(), newIdempotencyKey());
});
