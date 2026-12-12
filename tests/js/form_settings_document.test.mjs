import assert from 'node:assert/strict';
import { test } from 'node:test';
import {
  advancedSummary,
  afterSendingSummary,
  placesLine,
  privacyNotes,
  privacySummary,
  registeringNotes,
  retentionMonths,
} from '../../assets/admin/form/settings/formSettingsExtensions.js';

// The parameters mirror FormAfterSendingSection, FormPrivacySection and FormAdvancedSection::summary().

test('after sending says message or redirect, and whether the overview shows', () => {
  assert.deepEqual(afterSendingSummary({}).parameters, { ending: 'message', overview: 'no' });
  assert.deepEqual(
    afterSendingSummary({ redirectAfterSending: true, successLink: { href: 'abc', provider: 'page' }, showSummary: true }).parameters,
    { ending: 'redirect', overview: 'yes' },
  );
  assert.equal(afterSendingSummary({ redirectAfterSending: true, successLink: { href: '', provider: null } }).parameters.ending, 'message');
  assert.equal(afterSendingSummary({ redirectAfterSending: false, successLink: { href: 'abc' } }).parameters.ending, 'message');
});

test('retention follows the choice, and the site default from the server', () => {
  assert.equal(retentionMonths('6', 12), 6);
  assert.equal(retentionMonths('0', 12), 0);
  assert.equal(retentionMonths('default', 12), 12);
  assert.equal(retentionMonths('default', 0), 0);
  assert.equal(retentionMonths('default', undefined), null);
  assert.equal(retentionMonths('soon', 12), null);
});

test('privacy says how long answers are kept and whether a captcha is asked', () => {
  const server = { key: 'yiggle_hive.form.settings.privacy.summary', parameters: { siteMonths: 24 } };

  assert.deepEqual(privacySummary({ retentionMonths: '6', captchaEnabled: true }, server).parameters, {
    retention: 'months', months: 6, captcha: 'on', siteMonths: 24,
  });
  assert.deepEqual(privacySummary({ retentionMonths: 'default' }, server).parameters, {
    retention: 'months', months: 24, captcha: 'off', siteMonths: 24,
  });
  assert.equal(privacySummary({ retentionMonths: '0' }, server).parameters.retention, 'forever');
  assert.equal(privacySummary({ retentionMonths: 'default' }, null), null);
});

test('advanced names the layout and an own button text', () => {
  assert.deepEqual(advancedSummary({ renderVariant: 'inline', submitLabel: '  ' }).parameters, { variant: 'inline', button: 'standard', label: '' });
  assert.deepEqual(advancedSummary({ renderVariant: 'card', submitLabel: ' Sign up ' }).parameters, { variant: 'card', button: 'own', label: 'Sign up' });
});

test('a closing date in the past gets a note', () => {
  const now = new Date('2026-12-07T12:00:00');

  assert.deepEqual(Object.keys(registeringNotes({ closeOnDate: true, openUntil: '2026-12-01T00:00:00' }, now)), ['openUntil']);
  assert.deepEqual(registeringNotes({ closeOnDate: true, openUntil: '2027-01-01T00:00:00' }, now), {});
  assert.deepEqual(registeringNotes({ closeOnDate: false, openUntil: '2026-12-01T00:00:00' }, now), {});
  assert.deepEqual(registeringNotes({ closeOnDate: true, openUntil: null }, now), {});
});

test('keeping answers forever gets a note, also through the site default', () => {
  const summaries = (siteMonths) => ({ 'form.privacy': { key: 'x', parameters: { siteMonths } } });

  assert.equal(privacyNotes({ retentionMonths: '0' }).retentionMonths.key, 'yiggle_hive.form.settings.privacy.never_delete');
  assert.ok(privacyNotes({ retentionMonths: 'default', _summaries: summaries(0) }).retentionMonths);
  assert.deepEqual(privacyNotes({ retentionMonths: 'default', _summaries: summaries(12) }), {});
  assert.deepEqual(privacyNotes({ retentionMonths: '12' }), {});
});

test('the places line needs a count and a maximum', () => {
  assert.deepEqual(placesLine(3, 50), { taken: 3, max: 50 });
  assert.deepEqual(placesLine(3, '20'), { taken: 3, max: 20 });
  assert.equal(placesLine(null, 50), null);
  assert.equal(placesLine(3, null), null);
  assert.equal(placesLine(3, ''), null);
  assert.equal(placesLine(3, 0), null);
});
