import assert from 'node:assert/strict';
import { test } from 'node:test';
import { definitionProblems, rulesContradict, serverProblem } from '../../assets/admin/form/builder/definitionProblems.js';
import { onSaveResult } from '../../assets/admin/shared/saveErrors.js';

const fieldTypes = {
  text: { operators: ['is', 'is_not', 'is_filled', 'is_empty'], values: 'text' },
  choice: { operators: ['is', 'is_not', 'is_one_of'], values: 'options' },
  checkbox: { operators: ['is_checked', 'is_not_checked'], values: 'none' },
  wizard_repeatable_group: { operators: [], values: 'none' },
};
const types = { step: { form: { fields: { types: { wizard_repeatable_group: { form: { rowFields: { types: { text: {} } } } } } } } } };

const rule = (step, name, operator = 'is_filled', value = null) => ({ field: { step, name }, operator, value });
const all = (...rules) => ({ match: 'all', rules });

const valid = () => [
  { id: 's1', title: 'One', fields: [
    { id: 'f1', type: 'choice', name: 'size', label: 'Size', options: [{ label: 'Small', value: 's' }, { label: 'Large', value: 'l' }] },
    { id: 'f2', type: 'text', name: 'note', label: 'Note', required: true, conditions: all(rule('s1', 'size', 'is', 's')) },
    { id: 'f3', type: 'wizard_repeatable_group', name: 'people', label: 'People', rowFields: [
      { type: 'text', name: 'child', label: 'Child' },
      { type: 'text', name: 'age', label: 'Age', conditions: all(rule('@row', 'child')) },
    ] },
  ] },
  { id: 's2', title: 'Two', conditions: all(rule('s1', 'note')), fields: [
    { id: 'f4', type: 'choice', name: 'extra', label: 'Extra', options: [{ label: 'Yes', value: 'y', conditions: all(rule('s1', 'size', 'is', 'l')) }] },
  ] },
];

const problems = (steps) => definitionProblems(steps, types, fieldTypes).map(({ kind, step, field, row, option, name }) =>
  [kind, step, field, row, ...(option !== null ? [option] : []), ...(name !== null ? [name] : [])]);

test('a valid definition has no problems', () => {
  assert.deepEqual(problems(valid()), []);
  assert.deepEqual(definitionProblems(null, types, fieldTypes), []);
});

test('a step without fields is reported', () => {
  const steps = valid();
  steps[1].fields = [];

  assert.deepEqual(problems(steps), [['empty_step', 1, null, null]]);
});

test('fields and row fields without a label are reported', () => {
  const steps = valid();
  steps[0].fields[1].label = '  ';
  delete steps[0].fields[2].rowFields[0].label;

  assert.deepEqual(problems(steps), [['missing_label', 0, 1, null], ['missing_label', 0, 2, 0]]);
});

test('a name used twice in a step or a group is reported on the later field', () => {
  const steps = valid();
  steps[0].fields[1].name = 'size';
  steps[0].fields[2].rowFields[1].name = 'child';
  steps[1].fields[0].name = 'size';
  delete steps[1].conditions;

  assert.deepEqual(problems(steps), [
    ['duplicate_name', 0, 1, null, 'size'],
    ['duplicate_name', 0, 2, 1, 'child'],
  ]);
});

test('rules pointing to a deleted field or option are reported for steps, fields, row fields and options', () => {
  const steps = valid();
  steps[0].fields[0].options = [{ label: 'Medium', value: 'm' }];
  steps[0].fields[2].rowFields[1].conditions = all(rule('@row', 'gone'));
  steps[1].conditions = all(rule('s1', 'removed'));

  assert.deepEqual(problems(steps), [
    ['broken_condition', 0, 1, null],
    ['broken_condition', 0, 2, 1],
    ['broken_condition', 1, null, null],
    ['broken_option_condition', 1, 0, null, 0],
  ]);
});

test('a required field whose rules contradict each other can never become visible', () => {
  const steps = valid();
  steps[0].fields[1].conditions = all(rule('s1', 'size', 'is', 's'), rule('s1', 'size', 'is', 'l'));
  steps[0].fields[2].rowFields[1] = { ...steps[0].fields[2].rowFields[1], required: true, conditions: all(rule('@row', 'child'), rule('@row', 'child', 'is_empty')) };

  assert.deepEqual(problems(steps), [['never_visible', 0, 1, null], ['never_visible', 0, 2, 1]]);

  steps[0].fields[1].required = false;
  steps[0].fields[2].rowFields[1].required = false;
  assert.deepEqual(problems(steps), []);
});

test('rules contradict only when all must match on the same field', () => {
  assert.equal(rulesContradict(all(rule('s1', 'a', 'is', 'x'), rule('s1', 'a', 'is', 'y'))), true);
  assert.equal(rulesContradict(all(rule('s1', 'a', 'is', 'x'), rule('s1', 'a', 'is_not', 'x'))), true);
  assert.equal(rulesContradict(all(rule('s1', 'a', 'is_checked'), rule('s1', 'a', 'is_not_checked'))), true);
  assert.equal(rulesContradict(all(rule('s1', 'a', 'is', 'x'), rule('s1', 'a', 'is', 'x'))), false);
  assert.equal(rulesContradict(all(rule('s1', 'a', 'is', 'x'), rule('s1', 'b', 'is', 'y'))), false);
  assert.equal(rulesContradict({ match: 'any', rules: [rule('s1', 'a', 'is', 'x'), rule('s1', 'a', 'is', 'y')] }), false);
  assert.equal(rulesContradict(null), false);
});

test('a repeatable group without row fields is reported', () => {
  const steps = valid();
  steps[0].fields[2].rowFields = [];

  assert.deepEqual(problems(steps), [['empty_group', 0, 2, null]]);
});

test('a rejected save is mapped to the step, field and row it names', () => {
  const steps = valid();

  assert.deepEqual(serverProblem({ detail: 'Taken', location: { step: 's1', field: 'f3', row: 1 } }, steps), {
    kind: 'server', message: 'Taken', step: 0, field: 2, row: 1, option: null, name: null,
  });
  assert.deepEqual(serverProblem({ message: 'Rule', location: { step: 's2', field: 'unknown', row: null } }, steps), {
    kind: 'server', message: 'Rule', step: 1, field: null, row: null, option: null, name: null,
  });
  assert.equal(serverProblem({ detail: 'General' }, steps).step, null);
  assert.equal(serverProblem({ code: 1102, detail: 'Changed' }, steps), null);
  assert.equal(serverProblem('Errors occured when trying to save the data from the FormStore', steps), null);
});

test('save results reach the listeners and Sulu still gets the original outcome', async () => {
  const outcomes = [];
  let fail = true;
  const store = { save: () => (fail ? Promise.reject({ detail: 'No' }) : Promise.resolve('ok')) };
  const stop = onSaveResult(store, (error) => outcomes.push(error));
  onSaveResult(store, () => outcomes.push('second'));

  await assert.rejects(store.save(), { detail: 'No' });
  fail = false;
  assert.equal(await store.save(), 'ok');
  stop();
  await store.save();

  assert.deepEqual(outcomes, [{ detail: 'No' }, 'second', null, 'second', 'second']);
  assert.doesNotThrow(() => onSaveResult(null, () => {})());
});

test('a role held by a second field anywhere in the form is reported', () => {
  const steps = valid();
  steps[0].fields[1].role = 'vat_number';
  steps[1].fields.push({ id: 'f5', type: 'text', name: 'vat', label: 'VAT', role: 'vat_number' });
  steps[1].fields.push({ id: 'f6', type: 'text', name: 'company', label: 'Company', role: 'company_name' });

  assert.deepEqual(problems(steps), [['duplicate_role', 1, 1, null]]);
});
