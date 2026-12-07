import assert from 'node:assert/strict';
import { test } from 'node:test';
import { allowedActions, createActionRunner, isAllowedEndpoint } from '../../assets/admin/submission/sections/sectionActions.js';
import { replaceRow } from '../../assets/admin/submission/inbox/inboxState.js';

test('only endpoints of the Form Wizard admin API are allowed', () => {
  assert.equal(isAllowedEndpoint('/admin/api/hive/submissions/abc/resend-confirmation'), true);
  assert.equal(isAllowedEndpoint('/admin/api/contacts/1'), false);
  assert.equal(isAllowedEndpoint('https://example.test/admin/api/hive/x'), false);
  assert.equal(isAllowedEndpoint('//example.test/admin/api/hive/x'), false);
  assert.equal(isAllowedEndpoint('/admin/api/hive/../contacts/1'), false);
  assert.equal(isAllowedEndpoint('/admin/api/hive/x?redirect=/elsewhere'), false);
  assert.equal(isAllowedEndpoint(undefined), false);
});

test('actions with a foreign endpoint or missing label are not shown', () => {
  const section = {
    actions: [
      { key: 'mail', label: 'Mail again', endpoint: '/admin/api/hive/invoices/1/mail' },
      { key: 'away', label: 'Away', endpoint: 'https://evil.test/' },
      { key: 'nolabel', endpoint: '/admin/api/hive/x' },
    ],
  };

  assert.deepEqual(allowedActions(section).map((action) => action.key), ['mail']);
  assert.deepEqual(allowedActions({}), []);
});

test('an action that opens a dialog is shown only when that dialog is registered', () => {
  const section = {
    actions: [
      { key: 'refund', label: 'Refund money…', endpoint: '/admin/api/hive/submissions/abc/refund', dialog: 'refund' },
      { key: 'mail', label: 'Mail again', endpoint: '/admin/api/hive/invoices/1/mail', dialog: null },
      { key: 'odd', label: 'Odd', endpoint: '/admin/api/hive/x', dialog: 42 },
    ],
  };

  assert.deepEqual(allowedActions(section).map((action) => action.key), ['mail']);
  assert.deepEqual(allowedActions(section, (name) => name === 'refund').map((action) => action.key), ['refund', 'mail']);
});

test('a double click on an action posts once', async () => {
  let posts = 0;
  let release;
  const runner = createActionRunner(() => {
    posts += 1;

    return new Promise((resolve) => {
      release = resolve;
    });
  });
  const action = { key: 'mail', endpoint: '/admin/api/hive/invoices/1/mail' };

  const first = runner.run(action);
  const second = runner.run(action);
  assert.equal(await second, false);
  await Promise.resolve();
  release();

  assert.equal(await first, true);
  assert.equal(posts, 1);
  assert.equal(runner.running(), null);
});

test('a failure reports the server message and allows a retry', async () => {
  const states = [];
  let fail = true;
  const runner = createActionRunner(() => (fail ? Promise.reject(new Error('The invoice is already sent.')) : Promise.resolve()), (state) => states.push(state), 'Try again');
  const action = { key: 'mail', endpoint: '/admin/api/hive/invoices/1/mail' };

  assert.equal(await runner.run(action), false);
  assert.deepEqual(states.at(-1), { running: null, error: 'The invoice is already sent.' });

  fail = false;
  assert.equal(await runner.run(action), true);
  assert.deepEqual(states.at(-1), { running: null, error: null });
});

test('a failure without a message falls back to the general text', async () => {
  const states = [];
  const runner = createActionRunner(() => Promise.reject(new Error('')), (state) => states.push(state), 'Try again');

  await runner.run({ key: 'x', endpoint: '/admin/api/hive/x' });

  assert.equal(states.at(-1).error, 'Try again');
});

test('a changed row is replaced where it stands', () => {
  const rows = [{ id: 'a', handled: false }, { id: 'b', handled: false }, { id: 'c', handled: false }];

  assert.deepEqual(replaceRow(rows, { id: 'b', handled: true }).map((row) => row.handled), [false, true, false]);
  assert.equal(replaceRow(rows, null), rows);
});
