import test from 'node:test';
import assert from 'node:assert/strict';
import { buttonAttributes } from '../../assets/admin/shared/ui/buttonAttributes.js';

const element = () => {
  const attributes = new Map();

  return {
    attributes,
    setAttribute: (name, value) => attributes.set(name, value),
    removeAttribute: (name) => attributes.delete(name),
  };
};

test('sets the given attributes as strings and removes empty ones', () => {
  const button = element();
  button.attributes.set('aria-expanded', 'true');

  buttonAttributes({ 'aria-label': 'Remove', 'data-hive-focus': 'step:1', 'aria-expanded': false, title: undefined })(button);

  assert.deepEqual(Object.fromEntries(button.attributes), { 'aria-label': 'Remove', 'data-hive-focus': 'step:1' });
});

test('ignores the null React passes when the button unmounts', () => {
  assert.doesNotThrow(() => buttonAttributes({ 'aria-label': 'Remove' })(null));
});
