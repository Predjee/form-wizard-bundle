import assert from 'node:assert/strict';
import { test } from 'node:test';
import {
  PAYMENT_SETTINGS_EXTENSIONS,
  choiceValues,
  lacksProvider,
  missingRoles,
  paymentMailsSummary,
  paymentTextsSummary,
} from '../../assets/admin/commerce/settings/paymentSettingsExtensions.js';

const payment = { key: 'commerce.payment', fields: [{ name: 'paymentProvider', options: { values: [{ name: 'mollie', title: 'Mollie' }] } }] };

test('the provider choices come from the schema', () => {
  assert.deepEqual(choiceValues(payment, 'paymentProvider'), ['mollie']);
  assert.deepEqual(choiceValues(payment, 'currency'), []);
});

test('paying without a ready provider needs attention, a free form never does', () => {
  assert.equal(lacksProvider({ paymentMode: 'required', paymentProvider: 'mollie' }, payment), false);
  assert.equal(lacksProvider({ paymentMode: 'required', paymentProvider: 'stripe' }, payment), true);
  assert.equal(lacksProvider({ paymentMode: 'required', paymentProvider: null }, payment), true);
  assert.equal(lacksProvider({ paymentMode: 'none', paymentProvider: null }, payment), false);

  const { notes } = PAYMENT_SETTINGS_EXTENSIONS['commerce.payment'];
  assert.equal(notes({ paymentMode: 'required' }, new Date(), payment).paymentProvider.tone, 'attention');
});

test('selling to businesses or in the EU needs fields with those roles, as PaymentWarnings says', () => {
  const steps = [{ fields: [{ name: 'vat', role: 'vat_number' }] }];

  assert.deepEqual(missingRoles({ buyers: 'consumers', salesRegion: 'home_country', steps }), []);
  assert.deepEqual(missingRoles({ buyers: 'businesses', salesRegion: 'eu', steps }), ['billing_country']);
  assert.deepEqual(missingRoles({ buyers: 'consumers_and_businesses', salesRegion: 'home_country', steps: [] }), ['vat_number']);

  const { attention } = PAYMENT_SETTINGS_EXTENSIONS['commerce.customers'];
  assert.equal(attention({ paymentMode: 'none', buyers: 'businesses', steps: [] }), false);
  assert.equal(attention({ paymentMode: 'required', buyers: 'businesses', steps: [] }), true);
});

test('the summaries mirror the sections in PHP', () => {
  assert.equal(paymentTextsSummary({ paymentPendingTitle: 'Wait', paymentFailedText: ' ' }).parameters.count, 1);
  assert.deepEqual(paymentMailsSummary({ failedMailEnabled: true, reminderMailEnabled: true, reminderMailAfterHours: '24' }).parameters, {
    failed: 'yes', reminder: 'yes', hours: 24, refunded: 'no',
  });
  assert.equal(paymentMailsSummary({ reminderMailAfterHours: '' }, { parameters: { hours: 48 } }).parameters.hours, 48);
});
