// The *Payment* tab in the browser: summary formulas that say the same sentences as the commerce sections'
// summary() in PHP, and *Needs attention* where PaymentWarnings warns: online payment without a way of paying that is
// ready, or customers whose tax needs a field the form does not have. A tax number only counts where the seller's tax
// regime lets it change the tax on something the form sells. Free of React and Sulu so node tests cover it.

/** FormCharges::costsMoney() while typing: prices on the questions, or the fixed amount as it is typed. */
export const costsMoney = (data) => data.pricedFields === true || Number(data.fixedAmount) > 0;

/** FormCharges::collectsOnline(). */
export const paysOnline = (data) => costsMoney(data) && data.paymentMode === 'online';
const BUSINESSES = ['businesses', 'consumers_and_businesses'];

/** TaxQuoter::taxIdChangesTax() for what the form sells, as CustomerTaxSection reads it for the seller's regime. */
export const taxIdChangesTax = (data) => data.taxIdChangesTax === true;

/** Who buys and where only matter, and only show, while the seller charges tax. */
const asksCustomers = (data) => costsMoney(data) && data.sellerChargesTax === true;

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
  if (BUSINESSES.includes(data.buyers) && taxIdChangesTax(data)) {
    needed.push('tax_id');
  }
  if (data.salesRegion === 'abroad') {
    needed.push('billing_country');
  }
  const roles = (Array.isArray(data.steps) ? data.steps : [])
    .flatMap((step) => (Array.isArray(step?.fields) ? step.fields : []))
    .map((field) => field?.role);

  return needed.filter((role) => !roles.includes(role));
}

export const customersSummary = (data) => (data.sellerChargesTax === true ? {
  key: 'yiggle_hive.commerce.customers.summary',
  parameters: {
    own: data.customers === 'own' ? 'yes' : 'no',
    buyers: String(data.buyers ?? 'consumers'),
    region: String(data.salesRegion ?? 'home_country'),
  },
} : null);

/** What the EU VAT regime decides for a customer outside the EU, by what is sold (EuVatRules::outsideEu()). */
const EU_VAT_OUTSIDE_EU = {
  goods_sent: 'yiggle_hive.commerce.customers.abroad_eu_vat_export',
  digital: 'yiggle_hive.commerce.customers.abroad_eu_vat_registration',
  virtual_event: 'yiggle_hive.commerce.customers.abroad_eu_vat_seller_vat',
};

/** The note beside *Where are your customers?* for customers abroad under the seller's tax regime. */
function abroadNote(data) {
  if (data.taxRegime === 'own_rates') {
    return 'yiggle_hive.commerce.customers.abroad_own_rates';
  }

  if (data.taxRegime !== 'eu_vat') {
    return null;
  }
  const kind = (Array.isArray(data.supplyKinds) ? data.supplyKinds : []).find((candidate) => Object.hasOwn(EU_VAT_OUTSIDE_EU, candidate));

  return kind === undefined ? null : EU_VAT_OUTSIDE_EU[kind];
}

/**
 * Selling to businesses where their tax number cannot change the tax: say it only goes on the invoice.
 * Selling abroad: say what the seller's tax regime charges customers outside their reach.
 */
export function customersNotes(data) {
  if (!asksCustomers(data)) {
    return {};
  }

  const notes = {};
  if (BUSINESSES.includes(data.buyers) && !taxIdChangesTax(data)) {
    notes.buyers = { tone: 'info', key: 'yiggle_hive.commerce.customers.tax_id_invoice_only' };
  }
  const abroad = data.salesRegion === 'abroad' ? abroadNote(data) : null;
  if (abroad !== null) {
    notes.salesRegion = { tone: 'info', key: abroad };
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
    attention: (data) => asksCustomers(data) && missingRoles(data).length > 0,
    notes: (data) => customersNotes(data),
  },
  'commerce.invoices': { summary: invoicesSummary },
  'commerce.payment_texts': { summary: paymentTextsSummary },
  'commerce.payment_mails': { summary: paymentMailsSummary },
  'commerce.discount_codes': { summary: discountCodesSummary },
};
