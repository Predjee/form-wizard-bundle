import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { test } from 'node:test';

// The Sulu admin package cannot import assets/controllers, so it carries a copy; both must stay identical.
const read = (path) => readFileSync(new URL(path, import.meta.url), 'utf8');
const withoutCopyNotice = (source) => source.replace(/^(\/\/ Copy of[^\n]*\n\/\/[^\n]*\n)/, '');

test('admin copy of condition_rules.js matches the Stimulus original', () => {
  assert.equal(
    withoutCopyNotice(read('../../assets/admin/shared/condition_rules.js')),
    read('../../assets/controllers/submission/condition_rules.js'),
  );
});
