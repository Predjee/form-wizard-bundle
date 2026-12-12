import assert from 'node:assert/strict';
import { test } from 'node:test';
import { generalVariables, groupedVariables, insertAt, mailVariables, setFieldTypes, setGeneralVariables } from '../../assets/admin/notification/mail/mailVariables.js';

setFieldTypes({ content_block: { answers: false, rows: false }, repeatable_group: { answers: true, rows: true }, acme_list: { answers: true, rows: true } });

const labels = { step: 'Step', general: { reference: 'Reference', date: 'Date', total: 'Total', payment_status: 'Status', form: 'Form' } };

test('offers the general variables the admin config names, or the core ones without it', () => {
  setGeneralVariables(undefined);
  assert.deepEqual(generalVariables(), ['reference', 'date', 'form']);

  setGeneralVariables(['reference', 'date', 'total', 'payment_status', 'form']);
  assert.deepEqual(generalVariables(), ['reference', 'date', 'total', 'payment_status', 'form']);
});

test('lists general variables and named fields by label', () => {
  const variables = mailVariables([{ fields: [{ name: 'first_name', label: 'First name' }, { name: '' }] }, { fields: [{ name: 'first_name' }, { name: 'city' }] }], labels);

  assert.deepEqual(variables.map((variable) => variable.token).slice(5), ['{{first_name}}', '{{city}}']);
  assert.equal(variables[5].label, 'Step 1 · First name');
  assert.equal(variables[0].token, '{{reference}}');
});

test('inserts at the cursor or replaces the selection', () => {
  assert.deepEqual(insertAt('Hello !', '{{x}}', 6, 6), { value: 'Hello {{x}}!', cursor: 11 });
  assert.deepEqual(insertAt('Hello you', '{{x}}', 6, 9), { value: 'Hello {{x}}', cursor: 11 });
  assert.deepEqual(insertAt(null, '{{x}}'), { value: '{{x}}', cursor: 5 });
});

test('text blocks are not offered as variables', () => {
  const variables = mailVariables([{ fields: [{ name: 'intro', type: 'content_block' }, { name: 'city', type: 'text' }] }], labels);

  assert.deepEqual(variables.slice(5).map((variable) => variable.token), ['{{city}}']);
});

test('repeatable groups offer a repeat block, a list, the count and their row fields', () => {
  const steps = [{ fields: [{ name: 'participants', label: 'Participants', type: 'repeatable_group', rowFields: [{ name: 'firstName', label: 'First name' }, { name: 'distance' }] }] }];
  const groupLabels = { ...labels, group: { repeat: 'repeat', list: 'list', count: 'count', all: 'all', in_block: 'in block' } };

  const texts = mailVariables(steps, groupLabels, true).slice(5).map((variable) => variable.token);
  assert.deepEqual(texts, [
    '{{#participants}}\n{{nr}}. {{firstName}} {{distance}}\n{{/participants}}',
    '{{participants}}',
    '{{participants.count}}',
    '{{participants.firstName}}',
    '{{participants.distance}}',
    '{{firstName}}',
    '{{distance}}',
  ]);

  const subjects = mailVariables(steps, groupLabels).slice(5).map((variable) => variable.token);
  assert.deepEqual(subjects, ['{{participants}}', '{{participants.count}}', '{{participants.firstName}}', '{{participants.distance}}']);
});

test('a row field with the same name as a form field is still offered inside the repeat block', () => {
  const steps = [
    { fields: [{ name: 'lastName', label: 'Last name' }] },
    { fields: [{ name: 'participants', type: 'repeatable_group', rowFields: [{ name: 'lastName', label: 'Last name' }] }] },
  ];
  const groupLabels = { ...labels, group: { repeat: 'repeat', list: 'list', count: 'count', all: 'all', in_block: 'in block' } };

  const tokens = mailVariables(steps, groupLabels, true).slice(5);
  assert.equal(tokens.filter((variable) => variable.token === '{{lastName}}').length, 2);
});

test('a host field type that repeats rows gets the same group variables as the bundle group', () => {
  const steps = [{ fields: [{ name: 'team', label: 'Team', type: 'acme_list', rowFields: [{ name: 'member', label: 'Member' }] }] }];

  const groupLabels = { ...labels, group: { repeat: 'Repeat', list: 'All', count: 'Count', all: 'all', in_block: 'in block' } };

  assert.ok(mailVariables(steps, groupLabels).some((variable) => variable.token === '{{team.count}}'));
});

test('the picker shows general data first, then one section per step without the step in each label', () => {
  setGeneralVariables(undefined);
  const steps = [
    { fields: [{ name: 'name', label: 'Name', type: 'text' }] },
    { fields: [{ name: 'email', label: 'Email · work', type: 'email' }] },
  ];

  const groups = groupedVariables(mailVariables(steps, labels), 'General');

  assert.deepEqual(groups.map((group) => group.title), ['General', 'Step 1', 'Step 2']);
  assert.deepEqual(groups[0].variables.map((variable) => variable.label), ['Reference', 'Date', 'Form']);
  assert.deepEqual(groups[2].variables, [{ token: '{{email}}', label: 'Email · work' }]);
});
