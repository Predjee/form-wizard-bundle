import assert from 'node:assert/strict';
import { test } from 'node:test';
import { nameOf, newRecipient, receiverTypeOf, rowsOf } from '../../assets/admin/notification/mail/recipientRows.js';

test('a new recipient has the stored shape and receives the mail directly, always', () => {
  assert.deepEqual(newRecipient(), { type: 'receiver', email: '', name: null, receiverType: 'to', conditions: null });
});

test('only object rows are recipients', () => {
  const row = { email: 'office@example.com' };

  assert.deepEqual(rowsOf([row, null, 'x', 3]), [row]);
  assert.deepEqual(rowsOf(undefined), []);
  assert.deepEqual(rowsOf({}), []);
});

test('an unknown or missing receiver type reads as a direct recipient', () => {
  assert.equal(receiverTypeOf({ receiverType: 'bcc' }), 'bcc');
  assert.equal(receiverTypeOf({ receiverType: 'other' }), 'to');
  assert.equal(receiverTypeOf({}), 'to');
});

test('an emptied name is stored as no name', () => {
  assert.equal(nameOf('Office'), 'Office');
  assert.equal(nameOf('  '), null);
  assert.equal(nameOf(''), null);
});
