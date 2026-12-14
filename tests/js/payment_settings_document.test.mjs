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

const EU_VAT = { taxRegime: 'eu_vat', sellerChargesTax: true };
const OWN_RATES = { taxRegime: 'own_rates', sellerChargesTax: true, taxIdChangesTax: false };
const CHANGES = { ...EU_VAT, taxIdChangesTax: true };

test('selling to businesses or abroad needs fields with those roles, as PaymentWarnings says', () => {
  const steps = [{ fields: [{ name: 'tax', role: 'tax_id' }] }];

  assert.deepEqual(missingRoles({ ...CHANGES, buyers: 'consumers', salesRegion: 'home_country', steps }), []);
  assert.deepEqual(missingRoles({ ...CHANGES, buyers: 'businesses', salesRegion: 'abroad', steps }), ['billing_country']);
  assert.deepEqual(missingRoles({ ...CHANGES, buyers: 'consumers_and_businesses', salesRegion: 'home_country', steps: [] }), ['tax_id']);

  const { attention } = PAYMENT_SETTINGS_EXTENSIONS['commerce.customers'];
  assert.equal(attention({ ...CHANGES, pricedFields: false, buyers: 'businesses', steps: [] }), false);
  assert.equal(attention({ ...CHANGES, pricedFields: true, paymentMode: 'offline', buyers: 'businesses', steps: [] }), true);
  assert.equal(attention({ ...CHANGES, sellerChargesTax: false, pricedFields: true, buyers: 'businesses', steps: [] }), false, 'A seller without tax is never asked.');
});

test('a tax number is only needed where the seller\'s regime lets it change the tax on something the form sells', () => {
  assert.deepEqual(missingRoles({ ...EU_VAT, taxIdChangesTax: false, buyers: 'businesses', salesRegion: 'home_country', steps: [] }), []);
  assert.deepEqual(missingRoles({ ...CHANGES, buyers: 'businesses', salesRegion: 'home_country', steps: [] }), ['tax_id']);
  assert.deepEqual(missingRoles({ ...OWN_RATES, buyers: 'businesses', salesRegion: 'home_country', steps: [] }), []);

  assert.equal(customersNotes({ ...EU_VAT, taxIdChangesTax: false, pricedFields: true, buyers: 'businesses' }).buyers.key, 'yiggle_hive.commerce.customers.tax_id_invoice_only');
  assert.equal(customersNotes({ ...OWN_RATES, pricedFields: true, buyers: 'businesses' }).buyers.key, 'yiggle_hive.commerce.customers.tax_id_invoice_only');
  assert.deepEqual(customersNotes({ ...CHANGES, pricedFields: true, buyers: 'businesses' }), {});
  assert.deepEqual(customersNotes({ ...EU_VAT, pricedFields: true, buyers: 'consumers' }), {});
});

test('customers abroad get the note of the seller\'s regime for what the form sells', () => {
  const note = (data) => customersNotes({ pricedFields: true, buyers: 'consumers', salesRegion: 'abroad', ...data }).salesRegion?.key;

  assert.equal(note({ ...EU_VAT, supplyKinds: ['admission', 'goods_sent'] }), 'yiggle_hive.commerce.customers.abroad_eu_vat_export');
  assert.equal(note({ ...EU_VAT, supplyKinds: ['admission', 'digital'] }), 'yiggle_hive.commerce.customers.abroad_eu_vat_registration');
  assert.equal(note({ ...EU_VAT, supplyKinds: ['admission', 'virtual_event'] }), 'yiggle_hive.commerce.customers.abroad_eu_vat_seller_vat');
  assert.equal(note({ ...EU_VAT, supplyKinds: ['admission', 'service', 'goods_collected'] }), undefined);
  assert.equal(note({ ...EU_VAT, supplyKinds: ['constructor'] }), undefined);
  assert.equal(note({ ...OWN_RATES, supplyKinds: ['admission'] }), 'yiggle_hive.commerce.customers.abroad_own_rates');
  assert.equal(note({ taxRegime: 'uk_vat', sellerChargesTax: true, supplyKinds: ['digital'] }), undefined);
  assert.equal(note({ ...EU_VAT, supplyKinds: ['digital'], salesRegion: 'home_country' }), undefined);
  assert.deepEqual(customersNotes({ ...EU_VAT, pricedFields: false, supplyKinds: ['digital'], buyers: 'consumers', salesRegion: 'abroad' }), {});
  assert.deepEqual(customersNotes({ ...EU_VAT, sellerChargesTax: false, pricedFields: true, supplyKinds: ['digital'], salesRegion: 'abroad' }), {});
});

test('the customers summary says whether the form follows the shop, and is gone for a seller without tax', () => {
  assert.deepEqual(customersSummary({ sellerChargesTax: true, customers: 'shop', buyers: 'consumers' }).parameters, { own: 'no', buyers: 'consumers', region: 'home_country' });
  assert.deepEqual(customersSummary({ sellerChargesTax: true, customers: 'own', buyers: 'businesses', salesRegion: 'abroad' }).parameters, { own: 'yes', buyers: 'businesses', region: 'abroad' });
  assert.equal(customersSummary({ sellerChargesTax: false, customers: 'own' }), null);
});

test('the summaries mirror the sections in PHP', () => {
  assert.equal(paymentTextsSummary({ paymentPendingTitle: 'Wait', paymentFailedText: ' ' }).parameters.count, 1);
  assert.deepEqual(paymentMailsSummary({ failedMailEnabled: true, reminderMailEnabled: true, reminderMailAfterHours: '24' }).parameters, {
    failed: 'yes', reminder: 'yes', hours: 24, refunded: 'no',
  });
  assert.equal(paymentMailsSummary({ reminderMailAfterHours: '' }, { parameters: { hours: 48 } }).parameters.hours, 48);
});
