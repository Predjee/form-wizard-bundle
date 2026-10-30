import assert from 'node:assert/strict';
import { test } from 'node:test';
import { insertAt, mailVariables } from '../../assets/admin/fields/mailVariables.js';

const labels = { step: 'Step', general: { reference: 'Reference', date: 'Date', total: 'Total', payment_status: 'Status', form: 'Form' } };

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
