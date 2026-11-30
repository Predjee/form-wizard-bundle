import assert from 'node:assert/strict';
import { test } from 'node:test';
import { load, save, selectField, selectStep } from '../../assets/admin/form/builder/builderState.js';
import {
  addField, canMoveField, duplicateField, fieldDeleteImpact, moveField, moveWarnings, removeField, uniqueFieldName,
} from '../../assets/admin/form/builder/builderFields.js';
import { assertRoundTrip } from './support/roundTrip.mjs';

const rule = (step, name) => ({ field: { step, name }, operator: 'is_filled', value: null });

const steps = () => [
  {
    id: 'step-a', type: 'step', title: 'Details', fields: [
      { id: 'f-name', type: 'text', name: 'first_name', label: 'First name', width: 50, acme: { kept: true } },
      { id: 'f-member', type: 'checkbox', name: 'member', label: 'Member', prefillParam: 'member' },
      { id: 'f-card', type: 'text', name: 'card', label: 'Card', conditions: { match: 'all', rules: [rule('step-a', 'member')] } },
    ],
  },
  {
    id: 'step-b', type: 'step', title: 'Extras', conditions: { match: 'any', rules: [rule('step-a', 'member')] }, fields: [
      { id: 'f-pass', type: 'select', name: 'pass', label: 'Pass', options: [{ label: 'Gold', value: 'gold', conditions: { match: 'all', rules: [rule('step-a', 'member')] } }] },
      {
        id: 'f-people', type: 'repeatable_group', name: 'people', label: 'People', rowFields: [
          { type: 'text', name: 'child', label: 'Child', conditions: { match: 'all', rules: [rule('step-a', 'first_name')] } },
          { type: 'text', name: 'school', label: 'School', conditions: { match: 'all', rules: [rule('@row', 'child')] } },
        ],
      },
    ],
  },
  { id: 'step-c', type: 'step', title: 'Payment', fields: [{ id: 'f-c-name', type: 'text', name: 'card', label: 'Card again' }] },
];

const at = (step, field) => ({ step, field });
const ids = (list) => list.map((step) => [step.id, ...step.fields.map((field) => field.id)]);
const byId = (list) => new Map(list.flatMap((step) => step.fields).map((field) => [field.id, field]));

test('a moved field keeps its uuid, name and config, within a step and to another step', () => {
  const original = steps();
  const within = moveField(load(original), at(0, 0), at(0, 2));
  assert.deepEqual(ids(save(within))[0], ['step-a', 'f-member', 'f-card', 'f-name']);
  assert.equal(byId(save(within)).get('f-name'), original[0].fields[0]);

  const across = moveField(load(original), at(0, 0), at(2, 0));
  assert.deepEqual(ids(save(across)), [['step-a', 'f-member', 'f-card'], ['step-b', 'f-pass', 'f-people'], ['step-c', 'f-name', 'f-c-name']]);
  assert.equal(byId(save(across)).get('f-name'), original[0].fields[0]);
  assert.deepEqual(byId(save(across)).get('f-name'), steps()[0].fields[0]);
  assert.equal(across.selectedStep, 2);
  assert.equal(across.selectedField, 0);
  assert.deepEqual(original, steps());
});

test('without a position a field goes to the end of the target step', () => {
  const state = moveField(load(steps()), at(0, 1), { step: 2 });
  assert.deepEqual(ids(save(state))[2], ['step-c', 'f-c-name', 'f-member']);
});

test('rules follow a field to its new step; untouched parts stay the same objects', () => {
  const original = steps();
  const state = moveField(load(original), at(0, 1), at(1, 0));
  const [one, two, three] = save(state);

  assert.deepEqual(one.fields[1].conditions.rules[0].field, { step: 'step-b', name: 'member' });
  assert.deepEqual(two.conditions.rules[0].field, { step: 'step-b', name: 'member' });
  assert.deepEqual(two.fields[1].options[0].conditions.rules[0].field, { step: 'step-b', name: 'member' });
  assert.equal(two.fields[2].rowFields, original[1].fields[1].rowFields);
  assert.equal(three, original[2]);
  assert.deepEqual(Object.keys(two), Object.keys(original[1]));
});

test('a field cannot move to a step that has a field with the same name', () => {
  const state = load(steps());
  assert.equal(canMoveField(state.steps, at(0, 2), 2), false);
  assert.equal(moveField(state, at(0, 2), at(2, 0)), state);
  assert.equal(canMoveField(state.steps, at(0, 2), 0), true);
  assert.equal(moveField(state, at(0, 2), at(0, 2)), state);
  assert.equal(moveField(state, at(5, 0), at(0, 0)), state);
});

test('moving a field before a part that depends on it warns', () => {
  const moved = moveField(load(steps()), at(0, 1), at(2, 1));
  assert.deepEqual(moveWarnings(moved.steps, at(2, 1)), { dependents: ['Card', 'Extras', 'Pass'], sources: [], mail: false });

  const fine = moveField(load(steps()), at(0, 1), at(0, 0));
  assert.deepEqual(moveWarnings(fine.steps, at(0, 0)), { dependents: [], sources: [], mail: false });
});

test('moving a field before a field its own rule uses warns', () => {
  const moved = moveField(load(steps()), at(0, 2), at(0, 0));
  assert.deepEqual(moveWarnings(moved.steps, at(0, 0)).sources, ['Member']);

  const rows = moveField(load(steps()), at(1, 1), at(0, 0));
  assert.deepEqual(moveWarnings(rows.steps, at(0, 0)).sources, ['First name']);
});

test('mail rules on a field that changes step are reported', () => {
  const mail = { receivers: [{ email: 'a@b.c', conditions: { match: 'all', rules: [rule('step-a', 'member')] } }] };
  const moved = moveField(load(steps()), at(0, 1), at(1, 0));
  assert.equal(moveWarnings(moved.steps, at(1, 0), mail, 'step-a').mail, true);
  assert.equal(moveWarnings(moved.steps, at(1, 0), mail, 'step-b').mail, false);
});

test('a new field goes at the end of the step or below the selected field, with a unique name', () => {
  const end = addField(load(steps()), 'text', 'Text', 'new-1');
  assert.deepEqual(ids(save(end))[0], ['step-a', 'f-name', 'f-member', 'f-card', 'new-1']);
  assert.deepEqual(save(end)[0].fields[3], { id: 'new-1', type: 'text', name: 'text', label: 'Text' });
  assert.equal(end.selectedField, 3);

  const below = addField(selectField(load(steps()), 0), 'text', 'Text', 'new-2');
  assert.deepEqual(ids(save(below))[0], ['step-a', 'f-name', 'new-2', 'f-member', 'f-card']);
  assert.equal(addField(load([]), 'text', 'Text', 'x').steps.length, 0);
});

test('names are unique in the whole form and safe for the server', () => {
  const list = steps();
  assert.equal(uniqueFieldName(list, 'card'), 'card_2');
  assert.equal(uniqueFieldName([...list, { fields: [{ name: 'card_2' }] }], 'card'), 'card_3');
  assert.equal(uniqueFieldName(list, 'Über veld!'), 'ber_veld');
  assert.equal(uniqueFieldName(list, '---'), 'field');
  assert.equal(uniqueFieldName(list, 'x'.repeat(80)).length, 60);
});

test('a duplicate gets a new uuid, a unique name and copied rules, but no prefill name', () => {
  const original = steps();
  const state = duplicateField(selectStep(load(original), 0), 1, 'copy-1');
  const copy = save(state)[0].fields[2];

  assert.deepEqual(ids(save(state))[0], ['step-a', 'f-name', 'f-member', 'copy-1', 'f-card']);
  assert.deepEqual(copy, { id: 'copy-1', type: 'checkbox', name: 'member_copy', label: 'Member' });
  assert.equal(state.selectedField, 2);

  const card = duplicateField(load(original), 2, 'copy-2');
  const cardCopy = save(card)[0].fields[3];
  assert.deepEqual(cardCopy.conditions, original[0].fields[2].conditions);
  assert.notEqual(cardCopy.conditions, original[0].fields[2].conditions);
  assert.equal(duplicateField(load(original), 9, 'x').steps, original);
});

test('removing a field keeps the others', () => {
  const original = steps();
  const state = removeField(selectField(load(original), 1), 1);
  assert.deepEqual(ids(save(state))[0], ['step-a', 'f-name', 'f-card']);
  assert.equal(state.selectedField, null);
  assert.equal(save(state)[1], original[1]);
});

test('deleting a field lists the rules, mails and prefill name that use it', () => {
  const mail = {
    subject: 'New registration',
    mailTextCustomer: '<p>{{#people}}{{nr}}. {{child}}{{/people}}</p>',
    failedMailText: 'Member: {{ member | no }}',
    receivers: [{ conditions: { match: 'all', rules: [rule('step-a', 'member')] } }],
    customerTextBlocks: [{ text: 'Hi {{member.count}}' }],
  };

  assert.deepEqual(fieldDeleteImpact(steps(), at(0, 1), mail), {
    dependents: ['Card', 'Extras', 'Pass'], mails: ['admin', 'customer', 'payment_failed'], prefill: 'member',
  });
  assert.deepEqual(fieldDeleteImpact(steps(), at(1, 1), mail), { dependents: [], mails: ['customer'], prefill: '' });
  assert.deepEqual(fieldDeleteImpact(steps(), at(0, 0), { customerEmailToField: 'first_name' }), { dependents: ['Child'], mails: ['customer'], prefill: '' });
  assert.deepEqual(fieldDeleteImpact(steps(), at(0, 2), { subject: '{{card_number}}' }).mails, []);
});

test('field operations keep FW-901 round-trip fixtures intact when nothing changes', () => {
  assertRoundTrip((form) => ({ ...form, steps: save(moveField(load(form.steps), at(0, 0), at(0, 0))) }));
});
