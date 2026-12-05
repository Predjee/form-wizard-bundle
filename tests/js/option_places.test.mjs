import assert from 'node:assert/strict';
import { test } from 'node:test';
import { optionPaths, placesOf } from '../../assets/admin/form/builder/optionPlaces.js';

test('the capacity setting of an option points to its field and option', () => {
  assert.deepEqual(optionPaths('/steps/0/fields/2/options/1/capacity'), { field: '/steps/0/fields/2', option: '/steps/0/fields/2/options/1' });
  assert.equal(optionPaths('/steps/0/fields/2/options/1/price'), null);
  assert.equal(optionPaths('/steps/0/fields/2/rowFields/0/options/1/capacity'), null);
  assert.equal(optionPaths(undefined), null);
});

test('the places of a saved option follow the capacity being typed', () => {
  const usage = { fields: { 'field-a': { 0: { taken: 12, waiting: 3 }, vip: { taken: 1, waiting: 0 } } } };

  assert.deepEqual(placesOf(usage, { id: 'field-a' }, { value: 0 }, '50'), { taken: 12, waiting: 3, capacity: 50 });
  assert.deepEqual(placesOf(usage, { id: 'field-a' }, { value: 'vip' }, 2), { taken: 1, waiting: 0, capacity: 2 });
});

test('no line for an option without places, a new option or a field that was never saved', () => {
  const usage = { fields: { 'field-a': { vip: { taken: 1, waiting: 0 } } } };

  assert.equal(placesOf(usage, { id: 'field-a' }, { value: 'vip' }, ''), null);
  assert.equal(placesOf(usage, { id: 'field-a' }, { value: 'new' }, 5), null);
  assert.equal(placesOf(usage, { name: 'unsaved' }, { value: 'vip' }, 5), null);
  assert.equal(placesOf(null, { id: 'field-a' }, { value: 'vip' }, 5), null);
});
