import assert from 'node:assert/strict';
import { test } from 'node:test';
import { load, rowFieldRows, save, selectField, selectRow, selectStep } from '../../assets/admin/form/builder/builderState.js';
import {
  addRowField, duplicateRowField, moveRowField, removeRowField, rowFieldDeleteImpact, rowFieldTypeSchema, rowTypeCatalog,
  uniqueRowFieldName, updateRowField,
} from '../../assets/admin/form/builder/builderRows.js';
import { conditionStatuses } from '../../assets/admin/form/builder/conditionStatus.js';
import { settingsGroups } from '../../assets/admin/form/builder/settingsGroups.js';
import { assertRoundTrip, roundTripFixtures } from './support/roundTrip.mjs';

const rowRule = (name) => ({ field: { step: '@row', name }, operator: 'is_filled', value: null });

const steps = () => [
  {
    id: 'step-a', type: 'step', title: 'People', fields: [
      { id: 'f-intro', type: 'text', name: 'intro', label: 'Intro' },
      {
        id: 'f-people', type: 'wizard_repeatable_group', name: 'people', label: 'People', minRows: 1, acmeMode: 'compact', rowFields: [
          { type: 'text', name: 'child', label: 'Child', acme: { kept: true } },
          { type: 'text', name: 'school', label: 'School', conditions: { match: 'all', rules: [rowRule('child')] } },
          { type: 'choice', name: 'meal', label: 'Meal', options: [{ label: 'Veggie', value: 'v', conditions: { match: 'all', rules: [rowRule('child')] } }] },
        ],
      },
    ],
  },
];

const group = (state) => state.steps[0].fields[1];
const atGroup = (row = null) => selectRow(selectField(selectStep(load(steps()), 0), 1), row);

const types = {
  step: { form: { fields: { types: {
    text: { title: 'Text', form: { label: {} } },
    wizard_repeatable_group: { title: 'Group', form: { label: {}, minRows: {}, rowFields: { type: 'block', types: {
      text: { title: 'Text', form: { label: {}, conditions: {} } },
      checkbox: { title: 'Checkbox', form: { label: {} } },
    } } } },
  } } } },
};

test('a row field can only be selected inside the selected group', () => {
  assert.equal(atGroup(2).selectedRow, 2);
  assert.equal(atGroup(3).selectedRow, null);
  assert.equal(selectRow(selectField(selectStep(load(steps()), 0), 0), 0).selectedRow, null);
  assert.equal(selectField(atGroup(1), 0).selectedRow, null);
});

test('only the types allowed inside a group are offered there', () => {
  const catalog = [{ key: 'text', title: 'Text' }, { key: 'checkbox', title: 'Checkbox' }, { key: 'file_upload', title: 'Upload' }];

  assert.deepEqual(rowTypeCatalog(catalog, types, 'wizard_repeatable_group').map((type) => type.key), ['text', 'checkbox']);
  assert.deepEqual(rowTypeCatalog(catalog, types, 'text'), []);
  assert.deepEqual(rowFieldTypeSchema(types, 'wizard_repeatable_group', 'text'), { label: {}, conditions: {} });
  assert.equal(rowFieldTypeSchema(types, 'wizard_repeatable_group', 'file_upload'), null);
});

test('the group panel leaves the row fields to the canvas but keeps min and max rows', () => {
  const keys = settingsGroups(types.step.form.fields.types.wizard_repeatable_group.form).flatMap((g) => Object.keys(g.schema));

  assert.deepEqual(keys, ['label', 'minRows']);
});

test('a new row field goes below the selected one with a name unique in the group', () => {
  const next = addRowField(atGroup(0), 'text', 'Text');

  assert.deepEqual(group(next).rowFields[1], { type: 'text', name: 'text', label: 'Text' });
  assert.equal(next.selectedRow, 1);
  assert.equal(group(addRowField(next, 'text', 'Text')).rowFields[2].name, 'text_2');
  assert.equal(group(addRowField(atGroup(), 'checkbox', 'Checkbox')).rowFields.length, 4);
  assert.equal(uniqueRowFieldName(group(atGroup()), 'intro'), 'intro');
});

test('moving a row field keeps its object and every other key of the group', () => {
  const before = atGroup(0);
  const next = moveRowField(before, 0, 2);

  assert.deepEqual(rowFieldRows(group(next), []).map((row) => row.label), ['School', 'Meal', 'Child']);
  assert.equal(group(next).rowFields[2], group(before).rowFields[0]);
  assert.equal(next.selectedRow, 2);
  assert.equal(group(next).acmeMode, 'compact');
  assert.equal(moveRowField(before, 0, 3), before);
});

test('a row whose rule now uses a later row field is marked broken after a move', () => {
  const next = moveRowField(atGroup(0), 0, 2);

  assert.deepEqual(conditionStatuses(next.steps, null).of(0, 1, 0), { broken: true });
  assert.deepEqual(conditionStatuses(atGroup().steps, null).of(0, 1, 1), { broken: false });
  assert.equal(conditionStatuses(atGroup().steps, null).of(0, 1, 0), null);
});

test('a duplicated row field gets a unique name and its own copy of the settings', () => {
  const before = atGroup();
  const next = duplicateRowField(before, 0);

  assert.deepEqual(group(next).rowFields[1], { ...group(before).rowFields[0], name: 'child_copy' });
  assert.notEqual(group(next).rowFields[1].acme, group(before).rowFields[0].acme);
  assert.equal(next.selectedRow, 1);
});

test('editing a row field changes only that setting, never its type', () => {
  const before = atGroup(1);
  const next = updateRowField(before, 1, 'label', 'Class');

  const expected = steps();
  expected[0].fields[1].rowFields[1].label = 'Class';
  assert.deepStrictEqual(save(next), expected);
  assert.equal(updateRowField(before, 1, 'type', 'checkbox'), before);
});

test('deleting a row field lists the row fields whose rules use it', () => {
  assert.deepEqual(rowFieldDeleteImpact(group(atGroup()), 0), ['School', 'Meal']);
  assert.deepEqual(rowFieldDeleteImpact(group(atGroup()), 1), []);

  const next = removeRowField(atGroup(0), 0);
  assert.deepEqual(rowFieldRows(group(next), []).map((row) => row.label), ['School', 'Meal']);
  assert.equal(next.selectedRow, null);
});

test('selecting a row field of every group leaves the fixtures unchanged', () => {
  assertRoundTrip((form) => {
    let state = load(form.steps);
    form.steps.forEach((step, stepIndex) => step.fields.forEach((field, fieldIndex) => {
      if (Array.isArray(field.rowFields)) {
        state = selectRow(selectField(selectStep(state, stepIndex), fieldIndex), 0);
      }
    }));

    return { ...form, steps: save(state) };
  });
});

test('editing one row field label changes only that label', () => {
  for (const { name, form } of roundTripFixtures()) {
    const stepIndex = form.steps.findIndex((step) => step.fields.some((field) => Array.isArray(field.rowFields)));
    const fieldIndex = form.steps[stepIndex].fields.findIndex((field) => Array.isArray(field.rowFields));
    const state = selectRow(selectField(selectStep(load(structuredClone(form.steps)), stepIndex), fieldIndex), 1);

    const expected = structuredClone(form.steps);
    expected[stepIndex].fields[fieldIndex].rowFields[1].label = 'Edited label';
    assert.deepStrictEqual(save(updateRowField(state, 1, 'label', 'Edited label')), expected, `${name} changed more than the row label`);
  }
});
