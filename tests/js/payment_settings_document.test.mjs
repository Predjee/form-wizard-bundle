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
} from '../../assets/admin/payment/paymentSettingsExtensions.js';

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

const EU_VAT = { taxRegime: 'eu_vat', taxIdChangesTax: ['service', 'goods_sent', 'digital', 'virtual_event'] };
const OWN_RATES = { taxRegime: 'own_rates', taxIdChangesTax: [] };

test('selling to businesses or abroad needs fields with those roles, as PaymentWarnings says', () => {
  const steps = [{ fields: [{ name: 'tax', role: 'tax_id' }] }];

  assert.deepEqual(missingRoles({ ...EU_VAT, buyers: 'consumers', salesRegion: 'home_country', steps }), []);
  assert.deepEqual(missingRoles({ ...EU_VAT, supplyKind: 'service', buyers: 'businesses', salesRegion: 'abroad', steps }), ['billing_country']);
  assert.deepEqual(missingRoles({ ...EU_VAT, supplyKind: 'service', buyers: 'consumers_and_businesses', salesRegion: 'home_country', steps: [] }), ['tax_id']);

  const { attention } = PAYMENT_SETTINGS_EXTENSIONS['commerce.customers'];
  assert.equal(attention({ ...EU_VAT, pricedFields: false, supplyKind: 'service', buyers: 'businesses', steps: [] }), false);
  assert.equal(attention({ ...EU_VAT, pricedFields: true, paymentMode: 'offline', supplyKind: 'service', buyers: 'businesses', steps: [] }), true);
});

test('a tax number is only needed where the seller\'s regime lets it change the tax on what is sold', () => {
  for (const supplyKind of [undefined, 'admission', 'goods_collected']) {
    assert.deepEqual(missingRoles({ ...EU_VAT, supplyKind, buyers: 'businesses', salesRegion: 'home_country', steps: [] }), [], String(supplyKind));
  }
  for (const supplyKind of ['service', 'goods_sent', 'digital', 'virtual_event']) {
    assert.deepEqual(missingRoles({ ...EU_VAT, supplyKind, buyers: 'businesses', salesRegion: 'home_country', steps: [] }), ['tax_id'], supplyKind);
    assert.deepEqual(missingRoles({ ...OWN_RATES, supplyKind, buyers: 'businesses', salesRegion: 'home_country', steps: [] }), [], supplyKind);
  }

  assert.equal(customersNotes({ ...EU_VAT, pricedFields: true, supplyKind: 'admission', buyers: 'businesses' }).buyers.key, 'yiggle_hive.commerce.customers.tax_id_invoice_only');
  assert.equal(customersNotes({ ...OWN_RATES, pricedFields: true, supplyKind: 'service', buyers: 'businesses' }).buyers.key, 'yiggle_hive.commerce.customers.tax_id_invoice_only');
  assert.deepEqual(customersNotes({ ...EU_VAT, pricedFields: true, supplyKind: 'service', buyers: 'businesses' }), {});
  assert.deepEqual(customersNotes({ ...EU_VAT, pricedFields: true, supplyKind: 'admission', buyers: 'consumers' }), {});
});

test('customers abroad get the note of the seller\'s regime', () => {
  const note = (data) => customersNotes({ pricedFields: true, buyers: 'consumers', salesRegion: 'abroad', ...data }).salesRegion?.key;

  assert.equal(note({ ...EU_VAT, supplyKind: 'goods_sent' }), 'yiggle_hive.commerce.customers.abroad_eu_vat_export');
  assert.equal(note({ ...EU_VAT, supplyKind: 'digital' }), 'yiggle_hive.commerce.customers.abroad_eu_vat_registration');
  assert.equal(note({ ...EU_VAT, supplyKind: 'virtual_event' }), 'yiggle_hive.commerce.customers.abroad_eu_vat_seller_vat');
  for (const supplyKind of ['admission', 'service', 'goods_collected']) {
    assert.equal(note({ ...EU_VAT, supplyKind }), undefined, supplyKind);
  }
  assert.equal(note({ ...OWN_RATES, supplyKind: 'admission' }), 'yiggle_hive.commerce.customers.abroad_own_rates');
  assert.equal(note({ taxRegime: 'uk_vat', supplyKind: 'digital' }), undefined);
  assert.equal(note({ ...EU_VAT, supplyKind: 'digital', salesRegion: 'home_country' }), undefined);
  assert.deepEqual(customersNotes({ ...EU_VAT, pricedFields: false, supplyKind: 'digital', buyers: 'consumers', salesRegion: 'abroad' }), {});
  assert.deepEqual(customersSummary({ supplyKind: 'digital', buyers: 'consumers' }).parameters, { kind: 'digital', buyers: 'consumers', region: 'home_country' });
});

test('the summaries mirror the sections in PHP', () => {
  assert.equal(paymentTextsSummary({ paymentPendingTitle: 'Wait', paymentFailedText: ' ' }).parameters.count, 1);
  assert.deepEqual(paymentMailsSummary({ failedMailEnabled: true, reminderMailEnabled: true, reminderMailAfterHours: '24' }).parameters, {
    failed: 'yes', reminder: 'yes', hours: 24, refunded: 'no',
  });
  assert.equal(paymentMailsSummary({ reminderMailAfterHours: '' }, { parameters: { hours: 48 } }).parameters.hours, 48);
});
