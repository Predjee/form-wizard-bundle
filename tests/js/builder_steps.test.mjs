import assert from 'node:assert/strict';
import { test } from 'node:test';
import {
  addStep, canRemoveStep, load, moveStep, removeStep, save, selectedStep, selectStep, stepDeleteImpact, updateStep,
} from '../../assets/admin/form/builder/builderState.js';
import { uuidV7 } from '../../assets/admin/form/builder/uuid.js';
import { roundTripFixtures } from './support/roundTrip.mjs';

const rule = (step, name) => ({ field: { step, name }, operator: 'is_filled', value: null });

const steps = () => [
  { id: 'step-a', type: 'step', title: 'Details', acme: { kept: true }, fields: [
    { id: 'field-1', type: 'text', name: 'first_name', label: 'First name' },
    { type: 'checkbox', name: 'member', label: 'Member' },
  ] },
  { id: 'step-b', type: 'step', title: 'Extras', conditions: { match: 'all', rules: [rule('step-a', 'member')] }, fields: [
    { type: 'text', name: 'card', label: 'Card number', conditions: { match: 'any', rules: [rule('step-a', 'member')] } },
    { type: 'select', name: 'pass', label: 'Pass', options: [{ label: 'Gold', value: 'gold', conditions: { match: 'all', rules: [rule('step-a', 'first_name')] } }] },
    { type: 'repeatable_group', name: 'people', label: 'People', rowFields: [
      { type: 'text', name: 'child', label: 'Child', conditions: { match: 'all', rules: [rule('step-a', 'member')] } },
      { type: 'text', name: 'school', label: 'School', conditions: { match: 'all', rules: [rule('@row', 'child')] } },
    ] },
  ] },
  { id: 'step-c', type: 'step', title: 'Payment', fields: [] },
];

const identities = (list) => list.map((step) => [step.id, ...(step.fields ?? []).map((field) => field.name)]);

test('a new step goes after the selected step, is selected and leaves existing steps untouched', () => {
  const original = steps();
  const state = addStep(selectStep(load(original), 0), 'new-id');

  assert.deepEqual(state.steps.map((step) => step.id), ['step-a', 'new-id', 'step-b', 'step-c']);
  assert.deepEqual(selectedStep(state), { id: 'new-id', type: 'step', title: '', stepInstruction: '', fields: [] });
  assert.equal(state.steps[0], original[0]);
  assert.equal(state.steps[2], original[1]);
});

test('a form without steps gets its first step', () => {
  const state = addStep(load([]), 'first');

  assert.deepEqual(save(state).map((step) => step.id), ['first']);
  assert.equal(state.selectedStep, 0);
});

test('renaming changes only the edited key and keeps uuid, unknown keys and key order', () => {
  const original = steps();
  const state = updateStep(load(original), 0, 'title', 'Your details');
  const step = save(state)[0];

  assert.equal(step.title, 'Your details');
  assert.deepEqual(Object.keys(step), Object.keys(original[0]));
  assert.deepEqual({ ...step, title: 'Details' }, original[0]);
  assert.equal(step.fields, original[0].fields);
  assert.equal(original[0].title, 'Details');
});

test('the instruction is editable, other keys are not', () => {
  const state = load(steps());

  assert.equal(save(updateStep(state, 1, 'stepInstruction', '<p>Hi</p>'))[1].stepInstruction, '<p>Hi</p>');
  assert.equal(updateStep(state, 1, 'id', 'other'), state);
  assert.equal(updateStep(state, 9, 'title', 'x'), state);
});

test('reordering keeps every uuid and field name, and the selection follows its step', () => {
  const original = steps();
  const state = moveStep(selectStep(load(original), 0), 0, 2);

  assert.deepEqual(save(state).map((step) => step.id), ['step-b', 'step-c', 'step-a']);
  assert.deepEqual(identities(save(state)).sort(), identities(original).sort());
  assert.equal(selectedStep(state), original[0]);
  assert.equal(selectedStep(moveStep(selectStep(load(original), 2), 0, 1)), original[2]);
});

test('moves outside the list are ignored', () => {
  const state = load(steps());

  for (const [from, to] of [[0, 3], [-1, 0], [1, 1], [0.5, 1]]) {
    assert.equal(moveStep(state, from, to), state);
  }
});

test('a step can be removed while at least one step remains', () => {
  let state = selectStep(load(steps()), 2);

  state = removeStep(state, 0);
  assert.deepEqual(save(state).map((step) => step.id), ['step-b', 'step-c']);
  assert.equal(selectedStep(state).id, 'step-c');

  state = removeStep(state, 1);
  assert.deepEqual(save(state).map((step) => step.id), ['step-b']);
  assert.equal(selectedStep(state).id, 'step-b');
  assert.equal(canRemoveStep(state), false);
  assert.equal(removeStep(state, 0), state);
});

test('the delete impact counts fields and names everything with a condition on the step', () => {
  assert.deepEqual(stepDeleteImpact(steps(), 0), { fields: 2, dependents: ['Extras', 'Card number', 'Pass', 'Child'] });
  assert.deepEqual(stepDeleteImpact(steps(), 1), { fields: 3, dependents: [] });
  assert.deepEqual(stepDeleteImpact([{ title: 'No id' }], 0), { fields: 0, dependents: [] });
});

test('editing steps keeps the round-trip fixtures intact apart from the edit', () => {
  for (const { form } of roundTripFixtures()) {
    const there = moveStep(load(form.steps), 0, form.steps.length - 1);
    const back = moveStep(there, form.steps.length - 1, 0);

    assert.deepEqual(save(back), form.steps);
  }
});

test('uuidV7 encodes the time, the version and the variant', () => {
  const id = uuidV7(0x0192e7a01234, () => new Uint8Array(16).fill(0xff));

  assert.equal(id, '0192e7a0-1234-7fff-bfff-ffffffffffff');
  assert.match(uuidV7(), /^[0-9a-f]{8}-[0-9a-f]{4}-7[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/);
  assert.notEqual(uuidV7(), uuidV7());
});
