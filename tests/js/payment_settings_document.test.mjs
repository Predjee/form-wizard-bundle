import assert from 'node:assert/strict';
import { test } from 'node:test';
import {
  PAYMENT_SETTINGS_EXTENSIONS,
  choiceValues,
  costsMoney,
  paysOnline,
  lacksProvider,
  customersNotes,
  customersSummary,
  missingRoles,
  paymentMailsSummary,
  paymentTextsSummary,
} from '../../assets/admin/commerce/settings/paymentSettingsExtensions.js';

const payment = { key: 'commerce.payment', fields: [{ name: 'paymentProvider', options: { values: [{ name: 'mollie', title: 'Mollie' }] } }] };

test('the provider choices come from the schema', () => {
  assert.deepEqual(choiceValues(payment, 'paymentProvider'), ['mollie']);
  assert.deepEqual(choiceValues(payment, 'currency'), []);
});

test('a form costs money through its questions or the fixed amount being typed', () => {
  assert.equal(costsMoney({ pricedFields: true }), true);
  assert.equal(costsMoney({ pricedFields: false, fixedAmount: '12.50' }), true);
  assert.equal(costsMoney({ pricedFields: false, fixedAmount: '0' }), false);
  assert.equal(costsMoney({ pricedFields: false, fixedAmount: null }), false);
  assert.equal(paysOnline({ pricedFields: true, paymentMode: 'online' }), true);
  assert.equal(paysOnline({ pricedFields: true, paymentMode: 'offline' }), false);
  assert.equal(paysOnline({ pricedFields: false, paymentMode: 'online' }), false);
});

test('paying online without a ready provider needs attention, offline and free forms never do', () => {
  const online = { pricedFields: true, paymentMode: 'online' };
  assert.equal(lacksProvider({ ...online, paymentProvider: 'mollie' }, payment), false);
  assert.equal(lacksProvider({ ...online, paymentProvider: 'stripe' }, payment), true);
  assert.equal(lacksProvider({ ...online, paymentProvider: null }, payment), true);
  assert.equal(lacksProvider({ pricedFields: true, paymentMode: 'offline', paymentProvider: null }, payment), false);
  assert.equal(lacksProvider({ pricedFields: false, paymentMode: 'online', paymentProvider: null }, payment), false);

  const { notes } = PAYMENT_SETTINGS_EXTENSIONS['commerce.payment'];
  assert.equal(notes(online, new Date(), payment).paymentProvider.tone, 'attention');
});

test('selling to businesses or in the EU needs fields with those roles, as PaymentWarnings says', () => {
  const steps = [{ fields: [{ name: 'vat', role: 'vat_number' }] }];

  assert.deepEqual(missingRoles({ buyers: 'consumers', salesRegion: 'home_country', steps }), []);
  assert.deepEqual(missingRoles({ supplyKind: 'service', buyers: 'businesses', salesRegion: 'eu', steps }), ['billing_country']);
  assert.deepEqual(missingRoles({ supplyKind: 'service', buyers: 'consumers_and_businesses', salesRegion: 'home_country', steps: [] }), ['vat_number']);

  const { attention } = PAYMENT_SETTINGS_EXTENSIONS['commerce.customers'];
  assert.equal(attention({ pricedFields: false, supplyKind: 'service', buyers: 'businesses', steps: [] }), false);
  assert.equal(attention({ pricedFields: true, paymentMode: 'offline', supplyKind: 'service', buyers: 'businesses', steps: [] }), true);
});

test('a VAT number is only needed where what is sold lets it change the VAT', () => {
  for (const supplyKind of [undefined, 'admission', 'goods_collected']) {
    assert.deepEqual(missingRoles({ supplyKind, buyers: 'businesses', salesRegion: 'home_country', steps: [] }), [], String(supplyKind));
  }
  for (const supplyKind of ['service', 'goods_sent', 'digital', 'virtual_event']) {
    assert.deepEqual(missingRoles({ supplyKind, buyers: 'businesses', salesRegion: 'home_country', steps: [] }), ['vat_number'], supplyKind);
  }

  assert.equal(customersNotes({ pricedFields: true, supplyKind: 'admission', buyers: 'businesses' }).buyers.key, 'yiggle_hive.commerce.customers.vat_number_invoice_only');
  assert.deepEqual(customersNotes({ pricedFields: true, supplyKind: 'service', buyers: 'businesses' }), {});
  assert.deepEqual(customersNotes({ pricedFields: true, supplyKind: 'admission', buyers: 'consumers' }), {});
  for (const supplyKind of ['goods_sent', 'virtual_event']) {
    assert.equal(customersNotes({ pricedFields: true, supplyKind, buyers: 'consumers', salesRegion: 'eu' }).salesRegion.key, 'yiggle_hive.commerce.customers.outside_eu_untaxed', supplyKind);
  }
  assert.equal(customersNotes({ pricedFields: true, supplyKind: 'digital', buyers: 'consumers', salesRegion: 'eu' }).salesRegion.key, 'yiggle_hive.commerce.customers.outside_eu_registration');
  for (const supplyKind of ['admission', 'service', 'goods_collected']) {
    assert.equal(customersNotes({ pricedFields: true, supplyKind, buyers: 'consumers', salesRegion: 'eu' }).salesRegion, undefined, supplyKind);
  }
  assert.equal(customersNotes({ pricedFields: true, supplyKind: 'digital', buyers: 'consumers', salesRegion: 'home_country' }).salesRegion, undefined);
  assert.deepEqual(customersNotes({ pricedFields: false, supplyKind: 'digital', buyers: 'consumers', salesRegion: 'eu' }), {});
  assert.deepEqual(customersSummary({ supplyKind: 'digital', buyers: 'consumers' }).parameters, { kind: 'digital', buyers: 'consumers', region: 'home_country' });
});

test('the summaries mirror the sections in PHP', () => {
  assert.equal(paymentTextsSummary({ paymentPendingTitle: 'Wait', paymentFailedText: ' ' }).parameters.count, 1);
  assert.deepEqual(paymentMailsSummary({ failedMailEnabled: true, reminderMailEnabled: true, reminderMailAfterHours: '24' }).parameters, {
    failed: 'yes', reminder: 'yes', hours: 24, refunded: 'no',
  });
  assert.equal(paymentMailsSummary({ reminderMailAfterHours: '' }, { parameters: { hours: 48 } }).parameters.hours, 48);
});
