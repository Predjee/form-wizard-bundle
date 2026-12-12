import assert from 'node:assert/strict';
import { test } from 'node:test';
import { optionPaths, placesOf } from '../../assets/admin/form/builder/optionPlaces.js';

test('the capacity setting of an option points to its field and option', () => {
  assert.deepEqual(optionPaths('/steps/0/fields/2/options/1/capacity'), { field: '/steps/0/fields/2', rowField: null, option: '/steps/0/fields/2/options/1' });
  assert.equal(optionPaths('/steps/0/fields/2/options/1/price'), null);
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

test('an option inside a repeatable group points to its group, row field and option', () => {
  assert.deepEqual(optionPaths('/steps/0/fields/2/rowFields/0/options/1/capacity'), {
    field: '/steps/0/fields/2',
    rowField: '/steps/0/fields/2/rowFields/0',
    option: '/steps/0/fields/2/rowFields/0/options/1',
  });
});

test('the places of an option inside a repeatable group come from its row field', () => {
  const usage = { fields: {}, rows: { 'group-a': { distance: { '10km': { taken: 4, waiting: 1 } } } } };

  assert.deepEqual(placesOf(usage, { id: 'group-a' }, { value: '10km' }, 3, { name: 'distance' }), { taken: 4, waiting: 1, capacity: 3 });
  assert.equal(placesOf(usage, { id: 'group-a' }, { value: '10km' }, 3, { name: 'other' }), null);
  assert.equal(placesOf(usage, { id: 'group-a' }, { value: '10km' }, 3), null);
});
