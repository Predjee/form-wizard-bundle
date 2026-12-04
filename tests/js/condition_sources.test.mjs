import assert from 'node:assert/strict';
import { test } from 'node:test';
import { canNeverMatch, earlierSources, locate, optionsOf, ruleIssue } from '../../assets/admin/form/conditionSources.js';

const steps = [
  { id: 'one', title: 'Contact', fields: [{ name: 'kind', label: 'Kind of request', type: 'choice_with_price', options: [{ label: 'Quote', value: 'quote' }] }, { name: 'email', label: 'Email', type: 'email' }] },
  { id: 'two', title: '', fields: [{ name: 'extra', label: 'Extra', type: 'radio_with_price', yesLabel: 'Sure' }, { name: 'target', type: 'text' }, { name: '', type: 'text' }] },
];
const fieldTypes = { choice_with_price: { operators: ['is'], values: 'options' }, radio_with_price: { operators: ['is'], values: 'yes_no' }, email: { operators: ['is'], values: 'text' } };
const labels = { yes: 'Yes', no: 'No' };
const byKey = (groups) => new Map(groups.flatMap((group) => group.sources.map((source) => [source.key, source])));

test('mail rules may use every field of every step', () => {
  const location = locate('/receivers/0/conditions');
  assert.deepEqual(location, locate('/customerTextBlocks/2/conditions'));

  const steps = [
    { id: 'a', title: 'One', fields: [{ name: 'x', type: 'text' }] },
    { id: 'b', title: 'Two', fields: [{ name: 'y', type: 'text' }, { name: 'z', type: 'checkbox' }] },
  ];
  assert.deepEqual(
    earlierSources(steps, location).map((group) => group.sources.map((source) => source.key)),
    [['a::x'], ['b::y', 'b::z']],
  );
  assert.equal(locate('/receivers/0/name'), null);
});

test('display-only fields cannot be used in rules', () => {
  const steps = [{ id: 'a', fields: [{ name: 'intro', type: 'content_block' }, { name: 'x', type: 'text' }] }];
  const fieldTypes = { content_block: { operators: [] }, text: { operators: ['is'] } };

  assert.deepEqual(
    earlierSources(steps, { step: 1, field: null }, fieldTypes).flatMap((group) => group.sources.map((source) => source.key)),
    ['a::x'],
  );
});

test('locates field and step condition paths', () => {
  assert.deepEqual(locate('/steps/1/fields/2/conditions'), { step: 1, field: 2, row: null, option: false });
  assert.deepEqual(locate('/steps/3/conditions'), { step: 3, field: null, row: null, option: false });
  assert.equal(locate('/steps/1/fields/2/rowFields/0/rowFields/1/conditions'), null);
});

test('locates row field and option paths', () => {
  assert.deepEqual(locate('/steps/0/fields/2/rowFields/1/conditions'), { step: 0, field: 2, row: 1, option: false });
  assert.deepEqual(locate('/steps/0/fields/2/rowFields/1/options/3/conditions'), { step: 0, field: 2, row: 1, option: true });
  assert.deepEqual(locate('/steps/0/fields/2/options/0/conditions'), { step: 0, field: 2, row: null, option: true });
});

test('offers earlier fields of the same row inside a repeatable group', () => {
  const form = [{ id: 'one', fields: [{ name: 'email', type: 'email' }, { name: 'participants', type: 'wizard_repeatable_group', rowFields: [{ name: 'school', label: 'School', type: 'choice_with_price' }, { name: 'class', type: 'choice_with_price' }] }] }];
  const groups = earlierSources(form, locate('/steps/0/fields/1/rowFields/1/options/0/conditions'));
  assert.deepEqual(groups.map((group) => [Boolean(group.row), group.sources.map((source) => source.key)]), [[false, ['one::email']], [true, ['@row::school']]]);
});

test('offers only earlier, named fields grouped by step', () => {
  const groups = earlierSources(steps, { step: 1, field: 1 });
  assert.deepEqual(groups.map((group) => group.sources.map((source) => source.label)), [['Kind of request', 'Email'], ['Extra']]);
  assert.deepEqual(earlierSources(steps, { step: 1, field: null }).map((group) => group.stepIndex), [0]);
  assert.deepEqual(earlierSources(steps, { step: 0, field: 0 }), []);
});

test('skips steps without an id', () => {
  assert.deepEqual(earlierSources([{ fields: [{ name: 'a' }] }], { step: 1, field: null }), []);
});

test('derives options from the source field', () => {
  const sources = byKey(earlierSources(steps, { step: 1, field: 2 }));
  assert.deepEqual(optionsOf(sources.get('one::kind'), 'options', labels), [{ value: 'quote', label: 'Quote' }]);
  assert.deepEqual(optionsOf(sources.get('two::extra'), 'yes_no', labels), [{ value: '1', label: 'Sure' }, { value: '0', label: 'No' }]);
});

test('reports incomplete, missing and stale rules', () => {
  const sources = byKey(earlierSources(steps, { step: 1, field: 2 }));
  const issue = (rule) => ruleIssue(rule, sources, fieldTypes, labels);
  assert.equal(issue({ field: null, operator: null, value: null }), 'incomplete');
  assert.equal(issue({ field: { step: 'one', name: 'gone' }, operator: 'is', value: 'x' }), 'missing_field');
  assert.equal(issue({ field: { step: 'one', name: 'kind' }, operator: 'is', value: null }), 'incomplete');
  assert.equal(issue({ field: { step: 'one', name: 'kind' }, operator: 'is', value: 'deleted' }), 'missing_option');
  assert.equal(issue({ field: { step: 'one', name: 'kind' }, operator: 'is', value: 'quote' }), null);
  assert.equal(issue({ field: { step: 'one', name: 'email' }, operator: 'is_filled', value: null }), null);
});

test('detects conditions that can never match', () => {
  assert.equal(canNeverMatch({ match: 'all' }, [null, 'missing_field']), true);
  assert.equal(canNeverMatch({ match: 'any' }, [null, 'missing_field']), false);
  assert.equal(canNeverMatch({ match: 'any' }, ['missing_field']), true);
});

test('a field type with options of its own offers them named in the admin language', () => {
  const countries = [{ id: 'c', title: 'Where', fields: [{ name: 'country', label: 'Country', type: 'country' }, { name: 'next', type: 'text' }] }];
  const types = { country: { operators: ['is', 'is_one_of'], values: 'options', choices: ['NL', 'BE'] } };
  const source = byKey(earlierSources(countries, { step: 0, field: 1 })).get('c::country');

  assert.deepEqual(optionsOf(source, 'options', labels, types.country.choices), [{ value: 'NL', label: 'Netherlands' }, { value: 'BE', label: 'Belgium' }]);
  const sources = new Map([['c::country', source]]);
  assert.equal(ruleIssue({ field: { step: 'c', name: 'country' }, operator: 'is_one_of', value: ['BE'] }, sources, types, labels), null);
  assert.equal(ruleIssue({ field: { step: 'c', name: 'country' }, operator: 'is', value: 'XX' }, sources, types, labels), 'missing_option');
});
