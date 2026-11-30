import assert from 'node:assert/strict';
import { test } from 'node:test';
import { load, save, selectField, selectRow, selectStep } from '../../assets/admin/form/builder/builderState.js';
import { addField, updateField } from '../../assets/admin/form/builder/builderFields.js';
import { addRowField, updateRowField } from '../../assets/admin/form/builder/builderRows.js';
import { isNameLocked, isSaved, nameFromLabel, savedNames, submissionsOf } from '../../assets/admin/form/builder/fieldNames.js';
import { assertRoundTrip } from './support/roundTrip.mjs';

const steps = () => [
  {
    id: 'step-a', type: 'step', title: 'Details', fields: [
      { id: 'f-name', type: 'text', name: 'first_name', label: 'First name' },
      { id: 'f-people', type: 'wizard_repeatable_group', name: 'people', label: 'People', rowFields: [{ type: 'text', name: 'child', label: 'Child' }] },
    ],
  },
];

const fieldAt = (state, index) => save(state)[0].fields[index];

test('a name is made from the label: lower case, without accents, letters and digits joined by _', () => {
  assert.equal(nameFromLabel('E-mail address'), 'e_mail_address');
  assert.equal(nameFromLabel('  Één café, twee!  '), 'een_cafe_twee');
  assert.equal(nameFromLabel('???'), '');
  assert.equal(nameFromLabel(null), '');
});

test('a new field gets its name from the label, unique in the form', () => {
  const state = addField(load(steps()), 'text', 'First name', 'new-1');

  assert.equal(fieldAt(state, 2).name, 'first_name_2');
  assert.equal(fieldAt(addField(load(steps()), 'text', '', 'new-2'), 2).name, 'text');
});

test('a new field\'s name follows its label until the editor sets a name of their own', () => {
  let state = addField(load(steps()), 'email', 'Email', 'new-1');
  state = updateField(state, 2, 'label', 'Your e-mail', true);
  assert.equal(fieldAt(state, 2).name, 'your_e_mail');

  state = updateField(state, 2, 'label', 'First name', true);
  assert.equal(fieldAt(state, 2).name, 'first_name_2');

  state = updateField(state, 2, 'name', 'contact', true);
  state = updateField(state, 2, 'label', 'Contact address', true);
  assert.equal(fieldAt(state, 2).name, 'contact');
});

test('a saved field keeps its name when the label changes', () => {
  const state = updateField(selectStep(load(steps()), 0), 0, 'label', 'Given name', false);

  assert.deepEqual(fieldAt(state, 0), { id: 'f-name', type: 'text', name: 'first_name', label: 'Given name' });
});

test('a new row field\'s name follows its label, a saved one keeps it', () => {
  const atGroup = selectField(selectStep(load(steps()), 0), 1);
  let state = addRowField(atGroup, 'text', 'Text');
  state = updateRowField(state, 1, 'label', 'Date of birth', true);
  assert.equal(fieldAt(state, 1).rowFields[1].name, 'date_of_birth');

  state = updateRowField(selectRow(state, 0), 0, 'label', 'Name of the child', false);
  assert.equal(fieldAt(state, 1).rowFields[0].name, 'child');
});

test('stored names are read-only while the form has submissions or that is not known yet', () => {
  const saved = savedNames(steps());
  const [name, people] = steps()[0].fields;
  const usage = (submissions) => ({ submissions, webhooks: 0, fields: [{ id: 'f-name', step: 'step-a', name: 'first_name', submissions }] });

  assert.ok(isSaved(saved, name));
  assert.ok(isSaved(saved, people, people.rowFields[0]));
  assert.ok(!isSaved(saved, people, { name: 'school' }));
  assert.ok(!isSaved(saved, { id: 'new-1', name: 'x' }));

  assert.ok(isNameLocked(null, saved, name));
  assert.ok(isNameLocked(usage(3), saved, name));
  assert.ok(!isNameLocked(usage(0), saved, name));
  assert.ok(!isNameLocked(usage(3), saved, { id: 'new-1', name: 'x' }));
  assert.ok(!isNameLocked(usage(3), new Map(), name));

  assert.equal(submissionsOf(usage(3), 'f-name'), 3);
  assert.equal(submissionsOf(null, 'f-name'), 0);
});

test('opening the builder and reading saved names never changes a name', () => {
  assertRoundTrip((form) => {
    savedNames(form.steps);

    return { ...form, steps: save(load(form.steps)) };
  });
});
