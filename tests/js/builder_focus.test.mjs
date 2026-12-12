import assert from 'node:assert/strict';
import { test } from 'node:test';
import { focusId, focusMarked, itemKey, moveButtonAfter, positionAfterDelete } from '../../assets/admin/form/builder/builderFocus.js';

test('the key of an item is its uuid, or its position without one', () => {
  assert.equal(itemKey({ id: 'step-a' }, 3), 'step-a');
  assert.equal(itemKey({ id: '' }, 3), 'index-3');
  assert.equal(itemKey({}, 0), 'index-0');
  assert.equal(itemKey(undefined, 1), 'index-1');
});

test('a focus id combines kind and key', () => {
  assert.equal(focusId('field-up', 'abc'), 'field-up:abc');
  assert.equal(focusId('add-field'), 'add-field');
});

test('focus stays on the same move button until the item reaches the end of the list', () => {
  assert.equal(moveButtonAfter('up', 2, 4), 'up');
  assert.equal(moveButtonAfter('up', 0, 4), 'down');
  assert.equal(moveButtonAfter('down', 1, 4), 'down');
  assert.equal(moveButtonAfter('down', 3, 4), 'up');
});

test('after a delete the next item takes focus, else the previous one, else nothing', () => {
  assert.equal(positionAfterDelete(1, 3), 1);
  assert.equal(positionAfterDelete(3, 3), 2);
  assert.equal(positionAfterDelete(0, 0), null);
});

const element = (attribute, tag, children = []) => ({
  focused: false,
  getAttribute: () => attribute,
  matches: () => ['button', 'input', 'select', 'textarea'].includes(tag),
  querySelector: () => children[0] ?? null,
  focus() { this.focused = true; },
});

test('focusMarked focuses the marked control, or the first control inside a marked wrapper', () => {
  const button = element('field:a', 'button');
  const inner = element(null, 'button');
  const wrapper = element('add-field', 'span', [inner]);
  const root = { querySelectorAll: () => [button, wrapper] };

  assert.equal(focusMarked(root, 'field:a'), true);
  assert.equal(button.focused, true);
  assert.equal(focusMarked(root, 'add-field'), true);
  assert.equal(inner.focused, true);
  assert.equal(focusMarked(root, 'field:missing'), false);
  assert.equal(focusMarked(null, 'field:a'), false);
});
