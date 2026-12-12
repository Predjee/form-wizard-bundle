import assert from 'node:assert/strict';
import { test } from 'node:test';
import { fieldBadges } from '../../assets/admin/form/builder/fieldBadges.js';

test('a plain optional field has no badges', () => {
  assert.deepEqual(fieldBadges({ type: 'text', label: 'Name' }), []);
  assert.deepEqual(fieldBadges(undefined), []);
});

test('a required field with its own price shows both', () => {
  assert.deepEqual(fieldBadges({ required: true, price: 12.5 }), [{ kind: 'required' }, { kind: 'price', min: 12.5, max: 12.5 }]);
  assert.deepEqual(fieldBadges({ price: '4.50' }), [{ kind: 'price', min: 4.5, max: 4.5 }]);
});

test('a choice with priced options shows the lowest and highest price', () => {
  const field = { options: [{ price: 7.25 }, { price: 0 }, { price: 4.5 }, {}] };

  assert.deepEqual(fieldBadges(field), [{ kind: 'price', min: 4.5, max: 7.25 }]);
});

test('a zero or invalid price shows no price', () => {
  assert.deepEqual(fieldBadges({ price: 0 }), []);
  assert.deepEqual(fieldBadges({ price: 'abc', options: [{ price: -3 }] }), []);
});

test('a group counts the fields each row asks for', () => {
  assert.deepEqual(fieldBadges({ rowFields: [{}, {}] }), [{ kind: 'rows', count: 2 }]);
  assert.deepEqual(fieldBadges({ rowFields: [] }), [{ kind: 'rows', count: 0 }]);
});
