import assert from 'node:assert/strict';
import { test } from 'node:test';
import { earlierSources, ruleIssue, sourceKey } from '../../assets/admin/form/conditionSources.js';
import { moveField } from '../../assets/admin/form/builder/builderFields.js';
import { load, moveStep, save, selectField, selectStep } from '../../assets/admin/form/builder/builderState.js';
import { conditionStatuses } from '../../assets/admin/form/builder/conditionStatus.js';
import { definitionProblems } from '../../assets/admin/form/builder/definitionProblems.js';
import { memoizeLast } from '../../assets/admin/form/builder/memoizeLast.js';
import { roundTripFixtures } from './support/roundTrip.mjs';

const fieldTypes = {
  checkbox: { operators: ['is_checked', 'is_not_checked'], values: 'none' },
  text: { operators: ['is', 'is_not', 'is_filled', 'is_empty'], values: 'text' },
  integer: { operators: ['is', 'greater_than', 'less_than'], values: 'text' },
  quantity_with_price: { operators: ['is', 'greater_than', 'less_than'], values: 'text' },
  choice_with_price: { operators: ['is', 'is_not', 'is_one_of', 'is_none_of', 'is_filled'], values: 'options' },
  wizard_repeatable_group: { operators: [], values: 'none' },
};
const types = { step: { form: { fields: { types: { wizard_repeatable_group: { form: { rowFields: { types: { text: {} } } } } } } } } };

const largeForm = () => structuredClone(roundTripFixtures().find(({ name }) => name === 'large-form').form);

// The status as the builder computed it before memoizing: the earlier sources of every location on their own.
function statusPerLocation(steps, location, owner) {
  const rules = Array.isArray(owner?.conditions?.rules) ? owner.conditions.rules : [];
  if (rules.length === 0) {
    return null;
  }
  const sources = earlierSources(steps, { step: location.step, field: location.field ?? 0, row: location.row, option: false }, fieldTypes);
  const byKey = new Map(sources.flatMap((group) => group.sources.map((source) => [sourceKey(source.reference), source])));

  return { broken: rules.some((rule) => ['missing_field', 'missing_option'].includes(ruleIssue(rule, byKey, fieldTypes, { yes: '', no: '' }))) };
}

function assertSameAsPerLocation(steps) {
  const statuses = conditionStatuses(steps, fieldTypes);
  let checked = 0;
  const check = (owner, step, field = null, row = null, option = null) => {
    assert.deepEqual(statuses.of(step, field, row, option), statusPerLocation(steps, { step, field, row }, owner), `${step}/${field}/${row}/${option}`);
    checked += owner?.conditions ? 1 : 0;
  };
  const checkWithOptions = (owner, step, field, row = null) => {
    check(owner, step, field, row);
    (owner.options ?? []).forEach((option, index) => check(option, step, field, row, index));
  };

  steps.forEach((step, s) => {
    check(step, s);
    step.fields.forEach((field, f) => {
      checkWithOptions(field, s, f);
      (field.rowFields ?? []).forEach((rowField, r) => checkWithOptions(rowField, s, f, r));
    });
  });

  return checked;
}

test('the one-pass statuses equal the per-location sources on the large form', () => {
  const steps = largeForm().steps;

  assert.ok(assertSameAsPerLocation(steps) > 300);
  assert.equal(definitionProblems(steps, types, fieldTypes).filter(({ kind }) => kind.startsWith('broken')).length, 0);
});

test('the one-pass statuses equal the per-location sources after moves and a removed option', () => {
  let state = load(largeForm().steps);
  state = moveField(state, { step: 0, field: 0 }, { step: 0, field: 5 });
  state = moveStep(state, 3, 9);
  const steps = structuredClone(save(state));
  steps[1].fields[2].options.pop();
  steps[1].fields[3].conditions.rules[0].value = ['c'];

  assertSameAsPerLocation(steps);
  assert.ok(conditionStatuses(steps, fieldTypes).of(0, 0)?.broken);
  assert.ok(conditionStatuses(steps, fieldTypes).of(1, 3)?.broken);
});

test('opening, selecting and reordering a large form stays within a generous bound', () => {
  const form = largeForm();
  const before = structuredClone(form);
  const started = performance.now();

  for (let round = 0; round < 20; round += 1) {
    let state = load(form.steps);
    for (let step = 0; step < state.steps.length; step += 1) {
      state = selectField(selectStep(state, step), 5);
    }
    const reordered = moveStep(moveField(state, { step: 19, field: 0 }, { step: 19, field: 29 }), 0, 19);
    for (const steps of [state.steps, reordered.steps]) {
      const statuses = conditionStatuses(steps, fieldTypes);
      steps.forEach((step, s) => step.fields.forEach((field, f) => statuses.of(s, f)));
      definitionProblems(steps, types, fieldTypes);
    }
  }

  const elapsed = performance.now() - started;
  assert.ok(elapsed < 2000, `20 rounds took ${Math.round(elapsed)} ms`);
  assert.deepStrictEqual(form, before);
});

test('memoizeLast computes again only when an argument changes', () => {
  let calls = 0;
  const twice = memoizeLast((steps, factor) => {
    calls += 1;

    return steps.length * factor;
  });
  const steps = [1, 2];

  assert.equal(twice(steps, 2), 4);
  assert.equal(twice(steps, 2), 4);
  assert.equal(calls, 1);
  assert.equal(twice([1, 2], 2), 4);
  assert.equal(twice([1, 2], 3), 6);
  assert.equal(calls, 3);
});
