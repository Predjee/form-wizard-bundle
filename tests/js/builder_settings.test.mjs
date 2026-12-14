import assert from 'node:assert/strict';
import { test } from 'node:test';
import { updateField } from '../../assets/admin/form/builder/builderFields.js';
import { load, selectField, selectStep } from '../../assets/admin/form/builder/builderState.js';
import { fieldTypeSchema, settingsGroups } from '../../assets/admin/form/builder/settingsGroups.js';

const entry = (type, colSpan = 6) => ({ type, colSpan });

// Same order as FieldMetadataFactory::createFromHandler() plus the condition field of the visitor.
const priceSchema = {
  width: entry('single_select', 12),
  name: entry('text_line'),
  label: entry('text_line'),
  required: entry('checkbox', 4),
  includeInAdminMail: entry('checkbox', 4),
  includeInCustomerMail: entry('checkbox', 4),
  presentation: entry('single_select'),
  options: { type: 'block', colSpan: 12, types: { option: { form: { label: entry('text_line', 3), price: entry('hive_money', 3), hidden: entry('checkbox', 3) } } } },
  taxCategory: entry('single_select'),
  pricesExcludeTax: entry('checkbox'),
  prefillParam: entry('text_line'),
  prefillLocked: entry('checkbox'),
  conditions: entry('hive_condition', 12),
};

const types = { step: { form: { fields: { types: { choice_with_price: { form: priceSchema } } } } } };

const groupKeys = (groups) => groups.map((group) => [group.key, Object.keys(group.schema)]);

test('settings are grouped as general, options, mail and advanced', () => {
  assert.deepEqual(groupKeys(settingsGroups(priceSchema, { sellsToBusinesses: true })), [
    ['general', ['label', 'required', 'width']],
    ['options', ['presentation', 'options', 'taxCategory', 'pricesExcludeTax']],
    ['visibility', ['conditions']],
    ['mail', ['includeInAdminMail', 'includeInCustomerMail']],
    ['advanced', ['prefillParam', 'prefillLocked']],
  ]);
});

test('a form for consumers only keeps prices excluding tax under advanced', () => {
  const groups = Object.fromEntries(groupKeys(settingsGroups(priceSchema)));

  assert.deepEqual(groups.options, ['presentation', 'options', 'taxCategory']);
  assert.deepEqual(groups.advanced, ['prefillParam', 'prefillLocked', 'pricesExcludeTax']);
});

test('custom properties of an extension field type land in options', () => {
  const schema = { name: entry('text_line'), label: entry('text_line'), scale: entry('number'), acmeColor: entry('text_line') };

  assert.deepEqual(groupKeys(settingsGroups(schema)), [
    ['general', ['label']],
    ['options', ['scale', 'acmeColor']],
    ['advanced', []],
  ]);
});

test('the name is left to the builder\'s own setting in advanced, which stays even without other entries', () => {
  const groups = settingsGroups({ name: entry('text_line'), label: entry('text_line') });

  assert.deepEqual(groups.map((group) => [group.key, group.name]), [['general', false], ['advanced', true]]);
  assert.deepEqual(groupKeys(settingsGroups({ label: entry('text_line') })), [['general', ['label']]]);
});

test('id and type are not part of the panel', () => {
  const keys = settingsGroups({ ...priceSchema, id: entry('text_line'), type: entry('text_line') }).flatMap((group) => Object.keys(group.schema));

  assert.ok(!keys.includes('id'));
  assert.ok(!keys.includes('type'));
});

test('every entry spans the full panel width, nested block types included, without changing the metadata', () => {
  const options = settingsGroups(priceSchema).find((group) => group.key === 'options').schema;

  assert.equal(options.presentation.colSpan, 12);
  assert.equal(options.options.types.option.form.price.colSpan, 12);
  assert.equal(priceSchema.presentation.colSpan, 6);
  assert.equal(priceSchema.options.types.option.form.price.colSpan, 3);
});

test('checkboxes show as switches and amounts get the currency of the form, also inside blocks', () => {
  const groups = settingsGroups(priceSchema, { currency: 'EUR', locale: 'nl' });
  const schemaOf = (key) => groups.find((group) => group.key === key).schema;
  const option = schemaOf('options').options.types.option.form;

  assert.equal(schemaOf('general').required.type, 'hive_switch');
  assert.equal(schemaOf('mail').includeInAdminMail.type, 'hive_switch');
  assert.equal(option.hidden.type, 'hive_switch');
  assert.deepEqual(option.price.options, { currency: { name: 'currency', value: 'EUR' }, locale: { name: 'locale', value: 'nl' } });
  assert.equal(schemaOf('general').width.type, 'single_select');
  assert.equal(priceSchema.required.type, 'checkbox');
  assert.equal(priceSchema.options.types.option.form.price.options, undefined);
});

test('a type without metadata has no schema', () => {
  assert.equal(fieldTypeSchema(types, 'choice_with_price'), priceSchema);
  assert.equal(fieldTypeSchema(types, 'acme_unknown'), null);
  assert.deepEqual(settingsGroups(null), []);
});

const state = () => selectField(selectStep(load([
  { id: 's1', title: 'One', fields: [
    { id: 'f1', type: 'acme_rating', name: 'rating', label: 'Rating', acme: { scale: 5 }, required: false },
    { id: 'f2', type: 'text', name: 'other', label: 'Other' },
  ] },
]), 0), 0);

test('a changed setting keeps every other key and its order', () => {
  const before = state();
  const after = updateField(before, 0, 'label', 'Your rating');

  assert.deepEqual(after.steps[0].fields[0], { id: 'f1', type: 'acme_rating', name: 'rating', label: 'Your rating', acme: { scale: 5 }, required: false });
  assert.deepEqual(Object.keys(after.steps[0].fields[0]), Object.keys(before.steps[0].fields[0]));
  assert.equal(after.steps[0].fields[1], before.steps[0].fields[1]);
  assert.equal(before.steps[0].fields[0].label, 'Rating');
});

test('a setting the field did not have yet is added', () => {
  assert.equal(updateField(state(), 1, 'required', true).steps[0].fields[1].required, true);
});

test('the uuid and type of a field never change', () => {
  const before = state();

  assert.equal(updateField(before, 0, 'type', 'text'), before);
  assert.equal(updateField(before, 0, 'id', 'other'), before);
  assert.equal(updateField(before, 5, 'label', 'Missing'), before);
});
