import assert from 'node:assert/strict';
import { test } from 'node:test';
import { fieldRows, fieldTypeTitles, load, save, selectedStep, selectStep, stepTitle } from '../../assets/admin/form/builder/builderState.js';

const steps = [
  { id: 'step-1', title: ' Your details ', fields: [
    { id: 'field-1', type: 'text', name: 'first_name', label: 'First name', acme: { kept: true } },
    { type: 'email', name: 'email', label: '' },
  ] },
  { id: 'step-2', title: 'Payment' },
];

const types = { step: { title: 'Step', form: { fields: { types: { text: { title: 'Text', form: {} }, email: { title: '', form: {} } } } } } };

test('load selects the first step and save returns the same value', () => {
  const state = load(steps);

  assert.equal(selectedStep(state), steps[0]);
  assert.equal(save(state), steps);
});

test('a missing value loads as no steps', () => {
  for (const value of [null, undefined, {}]) {
    assert.equal(selectedStep(load(value)), null);
    assert.deepEqual(save(load(value)), []);
  }
});

test('selectStep changes the selection and ignores positions outside the list', () => {
  const state = load(steps);

  assert.equal(selectedStep(selectStep(state, 1)), steps[1]);
  assert.equal(selectStep(state, 2), state);
  assert.equal(selectStep(state, -1), state);
  assert.equal(selectStep(state, 0.5), state);
  assert.equal(save(selectStep(state, 1)), steps);
});

test('field rows show label, type title and a stable key', () => {
  assert.deepEqual(fieldRows(steps[0], fieldTypeTitles(types)), [
    { key: 'field-1', label: 'First name', typeLabel: 'Text', icon: 'su-pen' },
    { key: 'index-1', label: 'email', typeLabel: 'email', icon: 'su-pen' },
  ]);
  assert.deepEqual(fieldRows(steps[1], {}), []);
});

test('a field type without metadata falls back to its key', () => {
  assert.deepEqual(fieldTypeTitles(undefined), {});
  assert.equal(fieldRows({ fields: [{ type: 'acme_rating', label: 'Rating' }] }, {})[0].typeLabel, 'acme_rating');
});

test('step titles are trimmed text', () => {
  assert.equal(stepTitle(steps[0]), 'Your details');
  assert.equal(stepTitle({ title: null }), '');
});
