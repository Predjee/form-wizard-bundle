import assert from 'node:assert/strict';
import { test } from 'node:test';
import { fieldRows, fieldTypeCatalog, isPricedType, load, paletteGroups, save, selectedStep, selectStep, stepTitle } from '../../assets/admin/form/builder/builderState.js';

const steps = [
  { id: 'step-1', title: ' Your details ', fields: [
    { id: 'field-1', type: 'text', name: 'first_name', label: 'First name', acme: { kept: true } },
    { type: 'email', name: 'email', label: '' },
  ] },
  { id: 'step-2', title: 'Payment' },
];

const tag = (icon, category) => [{ name: 'hive_builder', priority: null, attributes: { icon, category } }];
const types = { step: { title: 'Step', form: { fields: { types: {
  text: { title: 'Text', form: {}, tags: tag('su-pen', 'basic') },
  email: { title: '', form: {}, tags: tag('su-envelope', 'basic') },
  textarea: { title: 'Text area', form: {}, tags: tag('su-align-left', 'basic') },
  choice_with_price: { title: 'Choice (with price)', form: {}, tags: tag('su-list-ul', 'choice') },
  consent: { title: 'Consent (privacy/terms)', form: {}, tags: tag('su-lock-check', 'choice') },
  content_block: { title: 'Text / image', form: {}, tags: tag('su-newspaper', 'content') },
  acme_rating: { title: 'Rating', form: {} },
  acme_odd: { title: 'Éénmalige code', form: {}, tags: tag('', 'exotic') },
} } } } };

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

test('field rows show label, type title, type icon and group, and a stable key', () => {
  assert.deepEqual(fieldRows(steps[0], fieldTypeCatalog(types)), [
    { key: 'field-1', label: 'First name', typeLabel: 'Text', icon: 'su-pen', category: 'basic' },
    { key: 'index-1', label: 'email', typeLabel: 'email', icon: 'su-envelope', category: 'basic' },
  ]);
  assert.deepEqual(fieldRows(steps[1], []), []);
});

test('a field type without metadata falls back to its key and the default icon', () => {
  assert.deepEqual(fieldTypeCatalog(undefined), []);
  assert.deepEqual(fieldRows({ fields: [{ type: 'acme_unknown', label: 'Rating' }] }, [])[0], {
    key: 'index-0', label: 'Rating', typeLabel: 'acme_unknown', icon: 'su-pen', category: 'advanced',
  });
});

test('a custom field type without presentation, or with an unknown category, is listed under advanced', () => {
  const catalog = fieldTypeCatalog(types);

  assert.deepEqual(catalog.find((type) => type.key === 'acme_rating'), { key: 'acme_rating', title: 'Rating', icon: 'su-pen', category: 'advanced', offered: true });
  assert.deepEqual(catalog.find((type) => type.key === 'acme_odd'), { key: 'acme_odd', title: 'Éénmalige code', icon: 'su-pen', category: 'advanced', offered: true });
});

test('the palette groups field types by category in a fixed order, sorted by title', () => {
  const groups = paletteGroups(fieldTypeCatalog(types));

  assert.deepEqual(groups.map((group) => group.category), ['basic', 'choice', 'content', 'advanced']);
  assert.deepEqual(groups[0].types.map((type) => type.key), ['email', 'text', 'textarea']);
  assert.deepEqual(groups[3].types.map((type) => type.key), ['acme_odd', 'acme_rating']);
});

test('tags in an array-like list, as Sulu\'s MobX 4 schema holds them, still place types in their group', () => {
  const arrayLike = (items) => ({ ...items, length: items.length });
  const observable = { step: { form: { fields: { types: {
    text: { title: 'Text', tags: arrayLike(tag('su-pen', 'basic')) },
    checkbox_with_price: { title: 'Checkbox (with price)', tags: arrayLike(tag('su-euro', 'price')) },
    hidden: { title: 'Hidden', tags: arrayLike(tag('su-hide', 'advanced')) },
  } } } } };

  const groups = paletteGroups(fieldTypeCatalog(observable));
  assert.deepEqual(groups.map((group) => group.category), ['basic', 'price', 'advanced']);
  assert.equal(groups[1].types[0].icon, 'su-euro');
  assert.deepEqual(paletteGroups(fieldTypeCatalog(observable), 'checkbox').map((group) => group.category), ['price']);
});

test('a field type the installation does not offer is left out of the palette but keeps its title on the form', () => {
  const withoutMoney = { step: { form: { fields: { types: {
    text: { title: 'Text', tags: tag('su-pen', 'basic') },
    checkbox_with_price: { title: 'Checkbox (with price)', tags: [{ name: 'hive_builder', attributes: { icon: 'su-euro', category: 'price', offered: 'false' } }] },
  } } } } };
  const catalog = fieldTypeCatalog(withoutMoney);

  assert.deepEqual(paletteGroups(catalog).map((group) => group.category), ['basic']);
  assert.deepEqual(paletteGroups(catalog, 'checkbox'), []);
  assert.equal(fieldRows({ fields: [{ type: 'checkbox_with_price', label: 'Lunch' }] }, catalog)[0].typeLabel, 'Checkbox (with price)');
});

test('the palette search matches titles regardless of case and accents and drops empty groups', () => {
  const catalog = fieldTypeCatalog(types);

  assert.deepEqual(paletteGroups(catalog, ' TEXT ').map((group) => [group.category, group.types.map((type) => type.key)]), [
    ['basic', ['text', 'textarea']],
    ['content', ['content_block']],
  ]);
  assert.deepEqual(paletteGroups(catalog, 'eenmalig')[0].types.map((type) => type.key), ['acme_odd']);
  assert.deepEqual(paletteGroups(catalog, 'nothing like this'), []);
});

test('step titles are trimmed text', () => {
  assert.equal(stepTitle(steps[0]), 'Your details');
  assert.equal(stepTitle({ title: null }), '');
});

test('a field type adds to the price only when its presentation tag says so', () => {
  const priced = { step: { form: { fields: { types: {
    choice_with_price: { tags: [{ name: 'hive_builder', attributes: { icon: 'su-list-ul', category: 'price', priced: 'true' } }] },
    text: { tags: [{ name: 'hive_builder', attributes: { icon: 'su-pen', category: 'basic', priced: 'false' } }] },
    acme_rating: {},
  } } } } };

  assert.equal(isPricedType(priced, 'choice_with_price'), true);
  assert.equal(isPricedType(priced, 'text'), false);
  assert.equal(isPricedType(priced, 'acme_rating'), false);
  assert.equal(isPricedType(priced, 'acme_unknown'), false);
  assert.equal(isPricedType(undefined, 'text'), false);
});
