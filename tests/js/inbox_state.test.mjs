import assert from 'node:assert/strict';
import { test } from 'node:test';
import {
  ALL_CHIP,
  appendPage,
  debounce,
  emptyStateOf,
  hasMore,
  listQuery,
  moveSelection,
  relativeTime,
  rowBadge,
  rowSummary,
  rowTitle,
  selectionFromAttribute,
} from '../../assets/admin/submission/inbox/inboxState.js';

const ids = ['a', 'b', 'c'];

test('arrow keys move one row and stop at the edges', () => {
  assert.equal(moveSelection(ids, 'a', 1), 'b');
  assert.equal(moveSelection(ids, 'b', -1), 'a');
  assert.equal(moveSelection(ids, 'c', 1), 'c');
  assert.equal(moveSelection(ids, 'a', -1), 'a');
});

test('without a selection down starts at the top and up at the bottom', () => {
  assert.equal(moveSelection(ids, null, 1), 'a');
  assert.equal(moveSelection(ids, 'gone', -1), 'c');
  assert.equal(moveSelection([], null, 1), null);
});

test('the selection comes from the URL attribute only when it is an id', () => {
  assert.equal(selectionFromAttribute('a'), 'a');
  assert.equal(selectionFromAttribute(''), null);
  assert.equal(selectionFromAttribute(undefined), null);
  assert.equal(selectionFromAttribute(42), null);
});

test('a next page adds only rows that are not shown yet', () => {
  const rows = appendPage([{ id: 'a' }, { id: 'b' }], [{ id: 'b' }, { id: 'c' }]);

  assert.deepEqual(rows.map((row) => row.id), ['a', 'b', 'c']);
  assert.equal(hasMore(rows, 3), false);
  assert.equal(hasMore(rows, 4), true);
});

test('the list request leaves out the default chip and an empty search', () => {
  assert.equal(listQuery({ page: 1, limit: 30, chip: ALL_CHIP, search: '' }), 'page=1&limit=30');
  assert.equal(listQuery({ page: 2, limit: 30, chip: 'to_do', search: 'an@example.test' }), 'page=2&limit=30&chip=to_do&search=an%40example.test');
  assert.equal(
    listQuery({ page: 1, limit: 30, chip: ALL_CHIP, search: '', filters: [['filter[answers][s::ticket][]', 'adult'], ['filter[answers][s::ticket][]', 'child']] }),
    'page=1&limit=30&filter%5Banswers%5D%5Bs%3A%3Aticket%5D%5B%5D=adult&filter%5Banswers%5D%5Bs%3A%3Aticket%5D%5B%5D=child',
  );
});

test('an empty form and an empty filter get different empty states', () => {
  const none = [{ key: ALL_CHIP, count: 0 }];
  const some = [{ key: ALL_CHIP, count: 4 }];

  assert.equal(emptyStateOf({ rows: [], counts: none, chip: ALL_CHIP, search: '' }), 'nobody');
  assert.equal(emptyStateOf({ rows: [], counts: some, chip: 'refunded', search: '' }), 'filtered');
  assert.equal(emptyStateOf({ rows: [], counts: none, chip: ALL_CHIP, search: 'x' }), 'filtered');
  assert.equal(emptyStateOf({ rows: [], counts: none, chip: ALL_CHIP, search: '', filtering: true }), 'filtered');
  assert.equal(emptyStateOf({ rows: [{ id: 'a' }], counts: some, chip: ALL_CHIP, search: '' }), null);
});

test('times read relative to now', () => {
  const now = Date.parse('2026-12-04T12:00:00Z');

  assert.equal(relativeTime('2026-12-04T09:00:00Z', now, 'en'), '3 hours ago');
  assert.equal(relativeTime('2026-12-04T11:59:40Z', now, 'en'), 'now');
  assert.equal(relativeTime('not a date', now, 'en'), '');
});

test('the pane follows only after the keys pause, and a cancelled call never runs', () => {
  const pending = new Map();
  let next = 0;
  const timers = {
    setTimeout: (fn, ms) => {
      pending.set(++next, { fn, ms });
      return next;
    },
    clearTimeout: (handle) => pending.delete(handle),
  };
  const calls = [];
  const follow = debounce((id) => calls.push(id), 150, timers);

  follow('a');
  follow('b');
  follow('c');
  assert.equal(pending.size, 1);
  const [[handle, timer]] = pending;
  assert.equal(timer.ms, 150);
  pending.delete(handle);
  timer.fn();
  assert.deepEqual(calls, ['c']);

  follow('d');
  follow.cancel();
  assert.equal(pending.size, 0);
  assert.deepEqual(calls, ['c']);
});

test('a row is called by the title the server worked out, else by its reference', () => {
  assert.equal(rowTitle({ title: ' Anna de Vries ', reference: 'K7M4-Q2XP' }), 'Anna de Vries');
  assert.equal(rowTitle({ title: '', reference: 'K7M4-Q2XP' }), 'K7M4-Q2XP');
  assert.equal(rowTitle({}), '');
});

test('a row shows its short answers only when there are any', () => {
  assert.equal(rowSummary({ summary: '10 km · 2' }), '10 km · 2');
  assert.equal(rowSummary({ summary: ' ' }), null);
  assert.equal(rowSummary({ summary: null }), null);
});

test('a row shows only its most urgent badge', () => {
  assert.equal(rowBadge({ submissionStatus: 'completed', status: 'Completed', handled: true }), null);
  assert.deepEqual(rowBadge({ submissionStatus: 'awaiting_payment', status: 'Awaiting payment' }), { kind: 'status', label: 'Awaiting payment' });
  assert.deepEqual(
    rowBadge({ submissionStatus: 'cancelled', status: 'Cancelled', paymentStatus: 'completed', overLimit: 2, handled: false }, true),
    { kind: 'status', label: 'Cancelled' },
  );
  assert.deepEqual(
    rowBadge({ submissionStatus: 'completed', status: 'Completed', paymentStatus: 'completed', overLimit: 1, handled: false }, true),
    { kind: 'over_limit' },
  );
  assert.deepEqual(
    rowBadge({ submissionStatus: 'cancelled', status: 'Cancelled', paymentStatus: 'completed', extraPayment: 'paid_after_cancelling' }),
    { kind: 'extra_payment', reason: 'paid_after_cancelling' },
  );
  assert.deepEqual(
    rowBadge({ submissionStatus: 'completed', status: 'Completed', paymentStatus: 'completed', overLimit: 1, extraPayment: 'paid_twice' }, true),
    { kind: 'extra_payment', reason: 'paid_twice' },
  );
  assert.equal(rowBadge({ submissionStatus: 'completed', status: 'Completed', extraPayment: 'other', handled: true }), null);
  assert.deepEqual(
    rowBadge({ submissionStatus: 'completed', status: 'Completed', paymentStatus: 'refunded', handled: false }, true),
    { kind: 'payment', status: 'refunded' },
  );
  assert.deepEqual(
    rowBadge({ submissionStatus: 'completed', status: 'Completed', paymentStatus: 'completed', handled: false }, true),
    { kind: 'not_handled' },
  );
  assert.deepEqual(
    rowBadge({ submissionStatus: 'completed', status: 'Completed', paymentStatus: 'completed', handled: true }, true),
    { kind: 'payment', status: 'completed' },
  );
});

test('a form that does not follow up its submissions never shows a row as not handled', () => {
  assert.equal(rowBadge({ submissionStatus: 'completed', status: 'Completed', handled: false }), null);
  assert.equal(rowBadge({ submissionStatus: 'completed', status: 'Completed', handled: false }, false), null);
});

test('debounce calls the timer functions without a receiver, as browsers require', () => {
  const calls = [];
  const timers = {
    setTimeout(callback) {
      assert.equal(this, undefined);
      calls.push('scheduled');
      callback();
      return 1;
    },
    clearTimeout() {
      assert.equal(this, undefined);
    },
  };
  const later = debounce(() => calls.push('ran'), 10, timers);

  later();
  later.cancel();

  assert.deepEqual(calls, ['scheduled', 'ran']);
});
