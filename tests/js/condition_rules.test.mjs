import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { test } from 'node:test';
import { isSatisfied } from '../../assets/controllers/submission/condition_rules.js';

const cases = JSON.parse(readFileSync(new URL('../Fixtures/condition-cases.json', import.meta.url), 'utf8'));

for (const { name, conditions, answers, expected } of cases) {
  test(name, () => assert.equal(isSatisfied(conditions, answers), expected));
}
