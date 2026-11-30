import assert from 'node:assert/strict';
import { test } from 'node:test';
import { load, save, selectStep } from '../../assets/admin/form/builder/builderState.js';
import { assertRoundTrip, roundTripFixtures } from './support/roundTrip.mjs';

test('the builder returns every form unchanged on load → save', () => {
  assertRoundTrip((form) => ({ ...form, steps: save(selectStep(load(form.steps), form.steps.length - 1)) }));
});

test('every round-trip fixture is loaded', () => {
  assert.deepEqual(roundTripFixtures().map(({ name }) => name), ['all-core-types', 'conditions-and-prices', 'custom-field-type']);
});

test('a transform that keeps the form passes', () => {
  assertRoundTrip((form) => JSON.parse(JSON.stringify(form)));
});

test('a transform that drops a key the admin does not know fails', () => {
  const dropUnknownKeys = (form) => {
    for (const step of form.steps) {
      for (const field of step.fields) {
        delete field.acme;
      }
    }

    return form;
  };

  assert.throws(() => assertRoundTrip(dropUnknownKeys), /custom-field-type changed/);
});

test('a transform that reorders option keys still passes', () => {
  assertRoundTrip((form) => {
    for (const step of form.steps) {
      for (const field of step.fields) {
        field.options = field.options?.map((option) => Object.fromEntries(Object.entries(option).reverse()));
        if (field.options === undefined) {
          delete field.options;
        }
      }
    }

    return form;
  });
});
