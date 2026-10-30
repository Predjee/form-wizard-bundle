import assert from 'node:assert/strict';
import { test } from 'node:test';
import { canNeverMatch, earlierSources, locate, optionsOf, ruleIssue } from '../../assets/admin/fields/conditionSources.js';

const steps = [
  { id: 'one', title: 'Contact', fields: [{ name: 'kind', label: 'Kind of request', type: 'choice_with_price', options: [{ label: 'Quote', value: 'quote' }] }, { name: 'email', label: 'Email', type: 'email' }] },
  { id: 'two', title: '', fields: [{ name: 'extra', label: 'Extra', type: 'radio_with_price', yesLabel: 'Sure' }, { name: 'target', type: 'text' }, { name: '', type: 'text' }] },
];
const fieldTypes = { choice_with_price: { operators: ['is'], values: 'options' }, radio_with_price: { operators: ['is'], values: 'yes_no' }, email: { operators: ['is'], values: 'text' } };
const labels = { yes: 'Yes', no: 'No' };
const byKey = (groups) => new Map(groups.flatMap((group) => group.sources.map((source) => [source.key, source])));

test('locates field and step condition paths', () => {
  assert.deepEqual(locate('/steps/1/fields/2/conditions'), { step: 1, field: 2 });
  assert.deepEqual(locate('/steps/3/conditions'), { step: 3, field: null });
  assert.equal(locate('/steps/1/fields/2/rowFields/0/conditions'), null);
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
