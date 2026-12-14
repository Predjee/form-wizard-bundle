import assert from 'node:assert/strict';
import { test } from 'node:test';
import { dateOfDay, isoDay, isReceivableDay } from '../../assets/admin/ordering/offlinePayment/receivedDay.js';

test('a day reads and writes in the editor\'s own calendar', () => {
  assert.equal(isoDay(new Date(2026, 0, 5, 23, 30)), '2026-01-05');
  assert.equal(isoDay(dateOfDay('2026-12-31')), '2026-12-31');
});

test('money can be received from the day of the order up to today', () => {
  assert.equal(isReceivableDay('2026-12-01', '2026-12-01', '2026-12-14'), true);
  assert.equal(isReceivableDay('2026-12-14', '2026-12-01', '2026-12-14'), true);
  assert.equal(isReceivableDay('2026-11-30', '2026-12-01', '2026-12-14'), false);
  assert.equal(isReceivableDay('2026-12-15', '2026-12-01', '2026-12-14'), false);
});

test('an empty or malformed day is never receivable', () => {
  assert.equal(isReceivableDay('', '2026-12-01', '2026-12-14'), false);
  assert.equal(isReceivableDay('14-12-2026', '2026-12-01', '2026-12-14'), false);
  assert.equal(isReceivableDay(null, '2026-12-01', '2026-12-14'), false);
});
