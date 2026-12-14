import assert from 'node:assert/strict';
import { test } from 'node:test';
import {
  SHOP_SETTINGS_EXTENSIONS,
  businessSummary,
  changeNotes,
  invoicesSummary,
  missingDetails,
  taxSummary,
} from '../../assets/admin/ordering/shopSettingsExtensions.js';

const complete = {
  companyName: 'Yiggle', address: 'Damrak 1', postalCode: '1012 LG', city: 'Amsterdam',
  iban: 'NL91ABNA0417164300', invoiceEmail: 'invoices@example.org', taxNumber: 'NL123456789B01', taxStatus: 'charged',
};

test('missing details follow ShopSettingsSummaries, the VAT number only while VAT is charged', () => {
  assert.deepEqual(missingDetails(complete), []);
  assert.deepEqual(missingDetails({ ...complete, taxNumber: '', city: ' ' }), ['city', 'taxNumber']);
  assert.deepEqual(missingDetails({ ...complete, taxNumber: null, taxStatus: 'not_charged' }), []);
  assert.deepEqual(businessSummary(complete).parameters, { missing: 0, filled: 'yes', seller: 'Yiggle, Amsterdam' });
  assert.equal(SHOP_SETTINGS_EXTENSIONS.business.attention({ ...complete, iban: '', invoicesInUse: true }), true);
  assert.equal(SHOP_SETTINGS_EXTENSIONS.business.attention({ ...complete, iban: '', invoicesInUse: false }), false);
});

test('without invoices the business sentence never counts missing invoice details', () => {
  assert.equal(businessSummary({ ...complete, iban: '', invoicesEnabled: true }).parameters.missing, 1);
  assert.equal(businessSummary({ ...complete, iban: '', invoicesEnabled: false }).parameters.missing, 0);
});

test('the business sentence names only what is filled in, and says so when nothing is', () => {
  assert.deepEqual(businessSummary({ city: 'Amsterdam' }).parameters, { missing: 0, filled: 'yes', seller: 'Amsterdam' });
  assert.deepEqual(businessSummary({ companyName: ' ', city: null }).parameters, { missing: 0, filled: 'no', seller: '' });
});

test('the tax sentence keeps the country name from the server', () => {
  assert.deepEqual(taxSummary({ taxStatus: 'not_charged' }, { parameters: { charges: 'yes', country: 'Netherlands' } }).parameters, {
    charges: 'no', country: 'Netherlands',
  });
  // Without the server's sentence the summary still names a country, so "at the rates of {country}" can be formatted.
  assert.deepEqual(taxSummary({ taxStatus: 'charged' }, null).parameters, { country: '', charges: 'yes' });
});

test('the invoice sentence shows the next number, or the server one while the format is not valid', () => {
  assert.equal(invoicesSummary({ invoicePrefix: 'YG-', invoiceNumberWithYear: true, invoiceNumberDigits: '4' }, null, 2027).parameters.number, 'YG-2027-0001');
  assert.equal(invoicesSummary({ invoiceNumberDigits: 2 }, null, 2027), null);
});

test('a changed sensitive setting says who is told', () => {
  const saved = { ...complete };

  assert.deepEqual(changeNotes(complete, saved), {});
  const iban = changeNotes({ ...complete, iban: 'NL02RABO0123456789' }, saved).iban;
  assert.deepEqual(iban.parameters, { count: 1, recipients: 'invoices@example.org' });
  assert.equal(iban.tone, 'info');

  const moved = changeNotes({ ...complete, invoiceEmail: 'new@example.org' }, saved).invoiceEmail;
  assert.equal(moved.parameters.recipients, 'invoices@example.org, new@example.org');

  const nobody = changeNotes({ ...complete, invoiceEmail: '', taxStatus: 'not_charged' }, { ...saved, invoiceEmail: '' });
  assert.equal(nobody.taxStatus.tone, 'attention');
});

test('VAT registrations outside the EU change by their countries, not their order', () => {
  const saved = { ...complete, vatRegistrations: ['CH', 'GB'] };

  assert.deepEqual(changeNotes({ ...saved, vatRegistrations: ['GB', 'CH'] }, saved), {});
  assert.deepEqual(changeNotes({ ...complete, vatRegistrations: [] }, complete), {});
  assert.deepEqual(Object.keys(changeNotes({ ...saved, vatRegistrations: ['GB'] }, saved)), ['vatRegistrations']);
});

test('notes stay in the section that holds the setting', () => {
  const business = { fields: [{ name: 'iban' }] };
  const notes = SHOP_SETTINGS_EXTENSIONS.business.notes({ ...complete, iban: 'X', taxStatus: 'not_charged' }, new Date(), business, complete);

  assert.deepEqual(Object.keys(notes), ['iban']);
});

test('the EU threshold needs an answer only while VAT is charged and the shop or a form sells abroad', () => {
  const { attention } = SHOP_SETTINGS_EXTENSIONS.tax;

  assert.equal(attention({ taxStatus: 'charged', taxRegime: 'eu_vat', salesRegion: 'abroad', euThreshold: null }), true);
  assert.equal(attention({ taxStatus: 'charged', taxRegime: 'eu_vat', salesRegion: 'abroad', euThreshold: 'below' }), false);
  assert.equal(attention({ taxStatus: 'charged', taxRegime: 'eu_vat', salesRegion: 'home_country', euThreshold: null }), false);
  assert.equal(attention({ taxStatus: 'charged', taxRegime: 'eu_vat', salesRegion: 'home_country', formsSellAbroad: true, euThreshold: null }), true);
  assert.equal(attention({ taxStatus: 'charged', taxRegime: 'own_rates', salesRegion: 'abroad', euThreshold: null }), false);
  assert.equal(attention({ taxStatus: 'not_charged', taxRegime: 'eu_vat', salesRegion: 'abroad', euThreshold: null }), false);
});
