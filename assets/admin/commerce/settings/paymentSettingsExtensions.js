// The *Payment* tab in the browser: summary formulas that say the same sentences as the commerce sections'
// summary() in PHP, and *Needs attention* where PaymentWarnings warns: online payment without a way of paying that is
// ready, or customers whose VAT needs a field the form does not have. A VAT number only counts where what is sold
// lets it change the VAT. Free of React and Sulu so node tests cover it.

/** FormCharges::costsMoney() while typing: prices on the questions, or the fixed amount as it is typed. */
export const costsMoney = (data) => data.pricedFields === true || Number(data.fixedAmount) > 0;

/** FormCharges::collectsOnline(). */
export const paysOnline = (data) => costsMoney(data) && data.paymentMode === 'online';
const BUSINESSES = ['businesses', 'consumers_and_businesses'];

/** SupplyKind::dependsOnVatNumber(): for admission and goods collected a VAT number never changes the VAT. */
export const vatNumberChangesVat = (data) => !['admission', 'goods_collected'].includes(data.supplyKind ?? 'admission');

/** The values a single select offers, from the field's choices in the settings schema. */
export function choiceValues(section, fieldName) {
  const field = (section?.fields ?? []).find((candidate) => candidate.name === fieldName);
  const values = field?.options?.values;

  return Array.isArray(values) ? values.map((entry) => (entry !== null && typeof entry === 'object' ? entry.name : entry)) : [];
}

/** Payment is on, but the chosen provider is missing or not among the ones that are ready. */
export function lacksProvider(data, section) {
  if (!paysOnline(data)) {
    return false;
  }
  const provider = typeof data.paymentProvider === 'string' ? data.paymentProvider : '';

  return provider === '' || !choiceValues(section, 'paymentProvider').includes(provider);
}

/** Roles the answers to *Who buys?* and *Where are your customers?* need and no top-level question has. */
export function missingRoles(data) {
  const needed = [];
  if (BUSINESSES.includes(data.buyers) && vatNumberChangesVat(data)) {
    needed.push('vat_number');
  }
  if (data.salesRegion === 'eu') {
    needed.push('billing_country');
  }
  const roles = (Array.isArray(data.steps) ? data.steps : [])
    .flatMap((step) => (Array.isArray(step?.fields) ? step.fields : []))
    .map((field) => field?.role);

  return needed.filter((role) => !roles.includes(role));
}

export const customersSummary = (data) => ({
  key: 'yiggle_hive.commerce.customers.summary',
  parameters: {
    kind: String(data.supplyKind ?? 'admission'),
    buyers: String(data.buyers ?? 'consumers'),
    region: String(data.salesRegion ?? 'home_country'),
  },
});

/** What sold leaves VAT out for customers outside the EU (TaxScheme::OutsideEu), whose own country may tax it. */
const UNTAXED_OUTSIDE_EU = ['goods_sent', 'digital', 'virtual_event'];

/** What sold carries a country's VAT outside the EU once the seller is registered there (SupplyKind::taxedWhereRegisteredOutsideEu). */
const TAXED_WHERE_REGISTERED_OUTSIDE_EU = ['digital'];

/**
 * Selling to businesses where their VAT number cannot change the VAT: say it only goes on the invoice.
 * Selling abroad what carries no VAT outside the EU: say their country may tax it, and whether the bundle charges it
 * once the seller is registered there.
 */
export function customersNotes(data) {
  if (!costsMoney(data)) {
    return {};
  }

  const notes = {};
  if (BUSINESSES.includes(data.buyers) && !vatNumberChangesVat(data)) {
    notes.buyers = { tone: 'info', key: 'yiggle_hive.commerce.customers.vat_number_invoice_only' };
  }
  if (data.salesRegion === 'eu' && UNTAXED_OUTSIDE_EU.includes(data.supplyKind)) {
    const key = TAXED_WHERE_REGISTERED_OUTSIDE_EU.includes(data.supplyKind) ? 'outside_eu_registration' : 'outside_eu_untaxed';
    notes.salesRegion = { tone: 'info', key: `yiggle_hive.commerce.customers.${key}` };
  }

  return notes;
}

export const invoicesSummary = (data) => ({
  key: 'yiggle_hive.commerce.invoices.summary',
  parameters: { mode: String(data.invoiceMode ?? 'off') },
});

export const discountCodesSummary = (data) => ({
  key: 'yiggle_hive.commerce.discount_codes.summary',
  parameters: { enabled: data.discountCodesEnabled === true ? 'yes' : 'no' },
});

const TEXTS = ['paymentPendingTitle', 'paymentPendingText', 'paymentFailedTitle', 'paymentFailedText'];

export const paymentTextsSummary = (data) => ({
  key: 'yiggle_hive.commerce.payment_texts.summary',
  parameters: { count: TEXTS.filter((name) => typeof data[name] === 'string' && data[name].trim() !== '').length },
});

export function paymentMailsSummary(data, server) {
  const hours = Number(data.reminderMailAfterHours);

  return {
    key: 'yiggle_hive.form.email.section_payment_summary',
    parameters: {
      failed: data.failedMailEnabled === true ? 'yes' : 'no',
      reminder: data.reminderMailEnabled === true ? 'yes' : 'no',
      hours: Number.isInteger(hours) && hours > 0 ? hours : server?.parameters?.hours ?? 0,
      refunded: data.refundedMailEnabled === true ? 'yes' : 'no',
    },
  };
}

export const PAYMENT_SETTINGS_EXTENSIONS = {
  'commerce.payment': {
    attention: (data, summary, section) => lacksProvider(data, section),
    notes: (data, now, section) => (lacksProvider(data, section)
      ? { paymentProvider: { tone: 'attention', key: 'yiggle_hive.commerce.payment.no_provider' } }
      : {}),
  },
  'commerce.customers': {
    summary: customersSummary,
    attention: (data) => costsMoney(data) && missingRoles(data).length > 0,
    notes: (data) => customersNotes(data),
  },
  'commerce.invoices': { summary: invoicesSummary },
  'commerce.payment_texts': { summary: paymentTextsSummary },
  'commerce.payment_mails': { summary: paymentMailsSummary },
  'commerce.discount_codes': { summary: discountCodesSummary },
};
