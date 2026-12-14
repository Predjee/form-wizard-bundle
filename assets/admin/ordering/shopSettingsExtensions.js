// The shop settings in the browser: the sentences of ShopSettingsSummaries recomputed while typing,
// *Needs attention* while a form sends invoices that still lack business details, and a note on every setting whose
// change is reported to the invoice address (ModifyShopSettingsMessageHandler). Free of React and Sulu so node tests
// cover it.
import { invoiceNumber } from './invoiceNumber.js';

const KEY = 'yiggle_hive.commerce.shop_settings.';
const CHARGED = 'charged';
const filled = (value) => typeof value === 'string' ? value.trim() !== '' : value !== null && value !== undefined;

/** Business details an invoice needs that are empty; a tax number only while tax is charged. */
export function missingDetails(data) {
  const required = ['companyName', 'address', 'postalCode', 'city', 'iban', 'invoiceEmail'];
  if (data.taxStatus === CHARGED) {
    required.push('taxNumber');
  }

  return required.filter((name) => !filled(data[name]));
}

export function businessSummary(data) {
  const seller = [data.companyName, data.city].filter(filled).map((value) => value.trim()).join(', ');

  return {
    key: `${KEY}business.summary`,
    parameters: { missing: data.invoicesEnabled === true ? missingDetails(data).length : 0, filled: seller === '' ? 'no' : 'yes', seller },
  };
}

/** The country's name only comes from the server, so it is kept while the country is unchanged. */
export function taxSummary(data, server) {
  return {
    key: `${KEY}tax.summary`,
    parameters: { country: '', ...(server?.parameters ?? {}), charges: data.taxStatus === CHARGED ? 'yes' : 'no' },
  };
}

/** The shop or a form sells abroad, as ShopSettingsForm shows the cross-border questions. */
export const sellsAbroad = (data) => data.salesRegion === 'abroad' || data.formsSellAbroad === true;

/** Under EU VAT, the shop or a form sells abroad while the EU threshold question is still open. */
export const needsThresholdAnswer = (data) => data.taxStatus === CHARGED && data.taxRegime === 'eu_vat' && sellsAbroad(data)
  && (data.euThreshold === null || data.euThreshold === undefined);

export function invoicesSummary(data, server, year = new Date().getFullYear()) {
  const number = invoiceNumber({
    prefix: data.invoicePrefix ?? '',
    withYear: data.invoiceNumberWithYear === true,
    digits: data.invoiceNumberDigits,
  }, 1, year);

  return number === null ? null : { key: `${KEY}invoices.summary`, parameters: { number } };
}

// Settings whose change is mailed to the old and the new invoice address; the field that holds each one.
const SENSITIVE = ['iban', 'taxNumber', 'taxStatus', 'checkVatNumbers', 'euThreshold', 'vatRegistrations', 'invoiceEmail'];

/** A list compares by its sorted entries, an empty one as no value. */
const comparable = (value) => {
  if (!Array.isArray(value)) {
    return value ?? null;
  }

  return value.length === 0 ? null : [...value].sort().join(',');
};

/** A note on each changed sensitive setting saying who will be told about the change. */
export function changeNotes(data, saved) {
  const changed = SENSITIVE.filter((name) => comparable(data[name]) !== comparable(saved?.[name]));
  if (changed.length === 0) {
    return {};
  }
  const recipients = [...new Set([saved?.invoiceEmail, data.invoiceEmail].filter((email) => typeof email === 'string' && email.trim() !== ''))];
  const note = {
    tone: recipients.length === 0 ? 'attention' : 'info',
    key: `${KEY}business.change_alert`,
    parameters: { count: recipients.length, recipients: recipients.join(', ') },
  };

  return Object.fromEntries(changed.map((name) => [name, note]));
}

const notes = (data, now, section, saved) => {
  const names = (section?.fields ?? []).map((field) => field.name);

  return Object.fromEntries(Object.entries(changeNotes(data, saved)).filter(([name]) => names.includes(name)));
};

export const SHOP_SETTINGS_EXTENSIONS = {
  business: { summary: businessSummary, attention: (data) => data.invoicesInUse === true && missingDetails(data).length > 0, notes },
  tax: { summary: taxSummary, attention: needsThresholdAnswer, notes },
  invoices: { summary: invoicesSummary },
};
