import assert from 'node:assert/strict';
import { test } from 'node:test';
import { conditionFieldTypes, conditionPhrase, conditionStatuses } from '../../assets/admin/form/builder/conditionStatus.js';
import { moveField } from '../../assets/admin/form/builder/builderFields.js';
import { load, updateStep } from '../../assets/admin/form/builder/builderState.js';

const fieldTypes = {
  text: { operators: ['is', 'is_filled'], values: 'text' },
  choice_with_price: { operators: ['is', 'is_one_of'], values: 'options' },
};

const rule = (step, name, operator = 'is_filled', value = null) => ({ field: { step, name }, operator, value });

const steps = () => [
  { id: 's1', title: 'One', fields: [
    { id: 'f1', type: 'choice_with_price', name: 'ticket', label: 'Ticket', options: [{ label: 'Adult', value: 'adult' }] },
    { id: 'f2', type: 'text', name: 'note', label: 'Note', conditions: { match: 'all', rules: [rule('s1', 'ticket', 'is', 'adult')] } },
  ] },
  { id: 's2', title: 'Two', conditions: { match: 'any', rules: [rule('s1', 'note')] }, fields: [
    { id: 'f3', type: 'text', name: 'plain', label: 'Plain' },
  ] },
];

test('the field types come from the conditions option of the step metadata', () => {
  const types = { step: { form: { conditions: { options: { field_types: { value: JSON.stringify(fieldTypes) } } } } } };

  assert.deepEqual(conditionFieldTypes(types), fieldTypes);
  assert.deepEqual(conditionFieldTypes({}), {});
  assert.deepEqual(conditionFieldTypes({ step: { form: { conditions: { options: { field_types: { value: '{' } } } } } }), {});
});

test('fields and steps without rules have no status', () => {
  assert.equal(conditionStatuses(steps(), fieldTypes).of(0, 0), null);
  assert.equal(conditionStatuses(steps(), fieldTypes).of(1, 0), null);
  assert.equal(conditionStatuses(steps(), fieldTypes).of(0, null), null);
});

test('valid rules on a field and a step are not broken', () => {
  assert.equal(conditionStatuses(steps(), fieldTypes).of(0, 1)?.broken, false);
  assert.equal(conditionStatuses(steps(), fieldTypes).of(1, null)?.broken, false);
});

test('a rule on a deleted option is broken', () => {
  const current = steps();
  current[0].fields[0].options = [{ label: 'Child', value: 'child' }];

  assert.equal(conditionStatuses(current, fieldTypes).of(0, 1)?.broken, true);
});

test('a rule on a deleted field is broken', () => {
  const current = steps();
  current[0].fields.splice(0, 1);

  assert.equal(conditionStatuses(current, fieldTypes).of(0, 0)?.broken, true);
});

test('sources are recalculated after a move: a source that now comes later breaks the rule', () => {
  const moved = moveField(load(steps()), { step: 0, field: 1 }, { step: 0, field: 0 });

  assert.equal(conditionStatuses(moved.steps, fieldTypes).of(0, 0)?.broken, true);
});

test('a step may not use its own fields', () => {
  const current = steps();
  current[1].conditions.rules = [rule('s2', 'plain')];

  assert.equal(conditionStatuses(current, fieldTypes).of(1, null)?.broken, true);
});

test('an incomplete rule is not reported as broken', () => {
  const current = steps();
  current[0].fields[1].conditions.rules = [{ field: null, operator: null, value: null }];

  assert.equal(conditionStatuses(current, fieldTypes).of(0, 1)?.broken, false);
});

test('step conditions are editable and keep the other step keys', () => {
  const conditions = { match: 'all', rules: [rule('s1', 'ticket')] };
  const state = updateStep(load(steps()), 1, 'conditions', conditions);

  assert.equal(state.steps[1].conditions, conditions);
  assert.deepEqual(Object.keys(state.steps[1]), Object.keys(steps()[1]));
  assert.equal(updateStep(load(steps()), 1, 'id', 'other').steps[1].id, 's2');
});

const words = {
  operator: (key) => ({ is: 'is', is_one_of: 'is one of', is_filled: 'is filled in' })[key],
  joiner: { all: 'and', any: 'or' },
  list: (values) => values.join(' or '),
};

test('a field rule reads as a phrase with the labels of the chosen options', () => {
  const current = steps();
  current[0].fields[0].options.push({ label: '15 km', value: 'long' });
  current[0].fields[1].conditions.rules = [rule('s1', 'ticket', 'is_one_of', ['adult', 'long'])];

  assert.equal(conditionPhrase(conditionStatuses(current, fieldTypes).of(0, 1), words), 'Ticket is one of Adult or 15 km');
});

test('rules without a value read without one and are joined by how they combine', () => {
  const current = steps();
  current[1].conditions.rules = [rule('s1', 'note'), rule('s1', 'ticket', 'is', 'adult')];

  assert.equal(conditionPhrase(conditionStatuses(current, fieldTypes).of(1, null), words), 'Note is filled in or Ticket is Adult');
});

test('incomplete and broken rules are left out of the phrase', () => {
  const current = steps();
  current[0].fields[1].conditions.rules = [{ field: null, operator: null, value: null }, rule('s1', 'gone')];

  assert.equal(conditionPhrase(conditionStatuses(current, fieldTypes).of(0, 1), words), null);
  assert.equal(conditionPhrase(null, words), null);
});
