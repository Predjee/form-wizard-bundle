import assert from 'node:assert/strict';
import { test } from 'node:test';
import { eventsOf, maskSecret, newWebhook, outcomeOf, savedAsShown, savedIndex, whenOf } from '../../assets/admin/webhook/webhookRows.js';

test('the "when" choice round-trips the stored events', () => {
  for (const events of [['submission.created'], ['submission.completed'], ['submission.created', 'submission.completed']]) {
    assert.deepEqual(eventsOf(whenOf(events)).sort(), [...events].sort());
  }
  assert.equal(whenOf(['submission.completed', 'submission.created']), 'both');
  assert.equal(whenOf([]), null);
  assert.equal(whenOf(undefined), null);
  assert.deepEqual(eventsOf('unknown'), []);
});

test('a new webhook has no id or secret and fires when a submission is completed', () => {
  assert.deepEqual(newWebhook(), { url: '', events: ['submission.completed'] });
});

test('test message and new secret wait until the card is saved as shown', () => {
  const saved = savedIndex([{ id: 'a', url: 'https://x.test/hook', events: ['submission.created'], secret: 's' }, { url: 'https://new.test' }]);

  assert.equal(saved.size, 1);
  assert.equal(savedAsShown({ id: 'a', url: 'https://x.test/hook', events: ['submission.created'] }, saved), true);
  assert.equal(savedAsShown({ id: 'a', url: 'https://other.test/hook', events: ['submission.created'] }, saved), false);
  assert.equal(savedAsShown({ id: 'a', url: 'https://x.test/hook', events: ['submission.completed'] }, saved), false);
  assert.equal(savedAsShown({ url: 'https://x.test/hook', events: ['submission.created'] }, saved), false);
});

test('the secret shows only its last four characters', () => {
  assert.equal(maskSecret('0123456789abcdef'), '••••••••••••cdef');
  assert.equal(maskSecret(undefined), '');
  assert.equal(maskSecret(''), '');
});

test('outcomes read without technical details', () => {
  assert.equal(outcomeOf(null).key, 'never');
  assert.deepEqual(outcomeOf({ succeeded: true, statusCode: 204 }), { key: 'delivered', tone: 'neutral', params: {} });
  assert.deepEqual(outcomeOf({ succeeded: false, refused: true }), { key: 'refused', tone: 'warning', params: {} });
  assert.deepEqual(outcomeOf({ succeeded: false, statusCode: 500 }), { key: 'answered_error', tone: 'warning', params: { status: 500 } });
  assert.deepEqual(outcomeOf({ succeeded: false, statusCode: null, error: 'Timeout' }), { key: 'unreachable', tone: 'warning', params: {} });
});
