import assert from 'node:assert/strict';
import { test } from 'node:test';
import { laterStepVisibility } from '../../assets/controllers/submission/stepper.js';

const rule = (step, name, operator, value) => ({ field: { step, name }, operator, ...(value === undefined ? {} : { value }) });
const step = (uuid, rules, external = {}) => ({ uuid, conditions: { match: 'all', rules, external } });

test('a later step follows the live answer of the current step', () => {
  const steps = [step('second', [rule('first', 'gate', 'is_checked')])];

  assert.equal(laterStepVisibility(steps, { first: { gate: true } }).get('second'), true);
  assert.equal(laterStepVisibility(steps, { first: { gate: false } }).get('second'), false);
});

test('a step reads embedded answers of earlier steps', () => {
  const steps = [step('third', [rule('first', 'choice', 'is', 'a')], { first: { choice: 'a' } })];

  assert.equal(laterStepVisibility(steps, { second: {} }).get('third'), true);
});

test('a live answer wins over the embedded one', () => {
  const steps = [step('third', [rule('second', 'choice', 'is', 'a')], { second: { choice: 'a' } })];

  assert.equal(laterStepVisibility(steps, { second: { choice: 'b' } }).get('third'), false);
});

test('answers of a step that turned hidden no longer count', () => {
  const steps = [
    step('second', [rule('first', 'gate', 'is_checked')]),
    step('third', [rule('second', 'extra', 'is_filled')], { second: { extra: 'stored' } }),
  ];

  const hidden = laterStepVisibility(steps, { first: { gate: false } });
  assert.equal(hidden.get('second'), false);
  assert.equal(hidden.get('third'), false);

  const shown = laterStepVisibility(steps, { first: { gate: true } });
  assert.equal(shown.get('second'), true);
  assert.equal(shown.get('third'), true);
});

test('an empty answer matches "is empty", like on the server', () => {
  const steps = [step('second', [rule('first', 'remark', 'is_empty')])];

  assert.equal(laterStepVisibility(steps, { first: { remark: '' } }).get('second'), true);
});
