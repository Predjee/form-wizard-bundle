import assert from 'node:assert/strict';
import { test } from 'node:test';
import { hasFieldErrors, isOpen, opensForSaveError, requestOpen, sectionKeysOf, summaryOf, takeOpenRequestAmong } from '../../assets/admin/shared/sectionToggleState.js';

const fields = { value: [{ name: 'retentionMonths', value: 'retentionMonths' }, { name: 'honeypot', value: 'honeypot' }] };

test('a section is open only while its toggle is true', () => {
  assert.equal(isOpen(true), true);
  for (const closed of [undefined, null, false, 'true', 1]) {
    assert.equal(isOpen(closed), false);
  }
});

test('the section keys come from the toggle parameter', () => {
  assert.deepEqual(sectionKeysOf(fields), ['retentionMonths', 'honeypot']);
  assert.deepEqual(sectionKeysOf(undefined), []);
  assert.deepEqual(sectionKeysOf({ value: [{ name: 'x' }, null] }), []);
});

test('a refused save opens the section only when it names one of its settings', () => {
  const keys = sectionKeysOf(fields);
  assert.equal(opensForSaveError({ detail: 'Pick a period', property: 'retentionMonths' }, keys), true);
  assert.equal(opensForSaveError({ detail: 'Pick a status', property: 'status' }, keys), false);
  assert.equal(opensForSaveError({ detail: 'Step is empty', location: { step: 'a' } }, keys), false);
  assert.equal(opensForSaveError(null, keys), false);
});

test('validation errors on one of its fields open the section', () => {
  const keys = sectionKeysOf(fields);
  assert.equal(hasFieldErrors({ honeypot: { keyword: 'required' } }, keys), true);
  assert.equal(hasFieldErrors({ title: { keyword: 'required' } }, keys), false);
  assert.equal(hasFieldErrors(undefined, keys), false);
});

test('the summary of the section is read from the resource', () => {
  const summaries = {
    'form.privacy': { key: 'yiggle_hive.form.settings.privacy.summary', parameters: { months: 12 } },
    'form.advanced': { key: 'yiggle_hive.form.settings.advanced.summary', parameters: [] },
  };

  assert.deepEqual(summaryOf(summaries, 'form.privacy'), { key: 'yiggle_hive.form.settings.privacy.summary', parameters: { months: 12 } });
  assert.deepEqual(summaryOf(summaries, 'form.advanced').parameters, {});
  assert.equal(summaryOf(summaries, 'mail.sender'), null);
  assert.equal(summaryOf(undefined, 'form.privacy'), null);
});

test('the settings document takes a request only for one of its sections', () => {
  requestOpen('form.privacy');
  assert.equal(takeOpenRequestAmong(['form.general']), null);
  assert.equal(takeOpenRequestAmong(['form.general', 'form.privacy']), 'form.privacy');
  assert.equal(takeOpenRequestAmong(['form.privacy']), null);
});
