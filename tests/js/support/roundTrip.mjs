import assert from 'node:assert/strict';
import { readdirSync, readFileSync } from 'node:fs';

const directory = new URL('../../Fixtures/RoundTrip/', import.meta.url);

/**
 * The forms of tests/Fixtures/RoundTrip, shared with FormRoundTripFunctionalTest.
 */
export function roundTripFixtures() {
  return readdirSync(directory)
    .filter((file) => file.endsWith('.json'))
    .sort()
    .map((file) => ({ name: file.replace(/\.json$/, ''), form: JSON.parse(readFileSync(new URL(file, directory), 'utf8')).form }));
}

/**
 * Asserts that `transform` (the builder's load → save) returns every fixture form unchanged.
 * The input is a deep copy, so a transform that mutates its input cannot hide a difference.
 */
export function assertRoundTrip(transform) {
  for (const { name, form } of roundTripFixtures()) {
    assert.deepStrictEqual(transform(structuredClone(form)), form, `${name} changed on load → save`);
  }
}
