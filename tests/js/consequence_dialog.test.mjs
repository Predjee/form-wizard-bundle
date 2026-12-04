import assert from 'node:assert/strict';
import { test } from 'node:test';
import { confirmLabel, createConfirmation, nextFocusIndex, Phase } from '../../assets/admin/shared/ui/consequenceDialogState.js';

const deferred = () => {
  let resolve;
  let reject;
  const promise = new Promise((res, rej) => {
    resolve = res;
    reject = rej;
  });

  return { promise, resolve, reject };
};

test('a second confirm while the first runs never starts the action again', async () => {
  const pending = deferred();
  let calls = 0;
  const phases = [];
  const confirmation = createConfirmation(() => {
    calls += 1;
    return pending.promise;
  }, (phase) => phases.push(phase));

  const first = confirmation.confirm();
  const second = confirmation.confirm();
  assert.equal(confirmation.phase(), Phase.SUBMITTING);
  assert.equal(confirmation.canConfirm(), false);
  assert.equal(await second, false);

  pending.resolve();
  assert.equal(await first, true);
  assert.equal(await confirmation.confirm(), false);
  assert.equal(calls, 1);
  assert.deepEqual(phases, [Phase.SUBMITTING, Phase.DONE]);
});

test('cancel is refused while the action runs and allowed before and after', async () => {
  const pending = deferred();
  const confirmation = createConfirmation(() => pending.promise);
  assert.equal(confirmation.canCancel(), true);

  const running = confirmation.confirm();
  assert.equal(confirmation.canCancel(), false);

  pending.resolve();
  await running;
  assert.equal(confirmation.canCancel(), true);
});

test('a failed action can be tried again, once at a time', async () => {
  let calls = 0;
  const confirmation = createConfirmation(() => {
    calls += 1;
    if (calls === 1) {
      throw new Error('provider down');
    }
    return Promise.resolve();
  });

  assert.equal(await confirmation.confirm(), false);
  assert.equal(confirmation.phase(), Phase.FAILED);
  assert.equal(confirmation.canConfirm(), true);

  const retry = confirmation.confirm();
  confirmation.confirm();
  assert.equal(await retry, true);
  assert.equal(calls, 2);
  assert.equal(confirmation.phase(), Phase.DONE);
});

test('the confirm button names the action and the amount', () => {
  assert.equal(confirmLabel('Refund', '€ 45,00'), 'Refund € 45,00');
  assert.equal(confirmLabel('Cancel order', null), 'Cancel order');
});

test('Tab keeps focus inside the dialog', () => {
  assert.equal(nextFocusIndex(0, 2, false), 1);
  assert.equal(nextFocusIndex(1, 2, false), 0);
  assert.equal(nextFocusIndex(0, 2, true), 1);
  assert.equal(nextFocusIndex(1, 2, true), 0);
  assert.equal(nextFocusIndex(-1, 2, false), 0);
  assert.equal(nextFocusIndex(-1, 2, true), 1);
  assert.equal(nextFocusIndex(0, 1, false), 0);
  assert.equal(nextFocusIndex(-1, 0, false), -1);
});
