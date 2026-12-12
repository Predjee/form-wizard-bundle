// Amounts arrive as integer minor units with the server's currency and locale; no float ever holds money.

const formatters = new Map();

function formatterFor(locale, currency) {
  const key = `${locale}|${currency}`;
  if (!formatters.has(key)) {
    formatters.set(key, new Intl.NumberFormat(locale, { style: 'currency', currency }));
  }

  return formatters.get(key);
}

/** The amount as an exact decimal string, e.g. 4500 with 2 digits gives "45.00" and -5 gives "-0.05". */
export function decimalString(minorUnits, digits) {
  const negative = minorUnits < 0;
  const units = String(Math.abs(minorUnits)).padStart(digits + 1, '0');
  const whole = units.slice(0, units.length - digits);
  const fraction = units.slice(units.length - digits);

  return `${negative ? '-' : ''}${whole}${digits > 0 ? `.${fraction}` : ''}`;
}

/**
 * "€ 45,00" for (4500, 'EUR', 'nl'); null when the input is not a safe integer amount with a known currency.
 * Intl formats the decimal string exactly, so large amounts do not lose cents.
 */
export function formatMoney(minorUnits, currency, locale) {
  if (!Number.isSafeInteger(minorUnits) || typeof currency !== 'string' || !/^[A-Z]{3}$/.test(currency)) {
    return null;
  }

  let formatter;
  try {
    formatter = formatterFor(locale, currency);
  } catch {
    return null;
  }

  return formatter.format(decimalString(minorUnits, formatter.resolvedOptions().maximumFractionDigits));
}

const CURRENCY_CODE = /^[A-Z]{3}$/;

function decimalFormatter(locale, currency) {
  try {
    return new Intl.NumberFormat(locale, { style: 'currency', currency });
  } catch {
    return null;
  }
}

/**
 * "€ 2,50" for a price typed in the builder (2.5, 'EUR', 'nl'); null without a usable amount or currency. Builder
 * prices are stored as the decimal the editor typed, the server turns them into minor units.
 */
export function formatDecimalMoney(amount, currency, locale) {
  if (typeof amount !== 'number' || !Number.isFinite(amount) || typeof currency !== 'string' || !CURRENCY_CODE.test(currency)) {
    return null;
  }

  return decimalFormatter(locale, currency)?.format(String(amount)) ?? null;
}

/**
 * How an amount input shows its currency: the symbol, before or after the number, and the decimals it takes
 * ({symbol: '€', after: false, digits: 2} for EUR in Dutch). Null for an unknown currency.
 */
export function currencyAffix(currency, locale) {
  if (typeof currency !== 'string' || !CURRENCY_CODE.test(currency)) {
    return null;
  }

  const formatter = decimalFormatter(locale, currency);
  if (formatter === null) {
    return null;
  }

  const parts = formatter.formatToParts(1);
  const symbolAt = parts.findIndex((part) => part.type === 'currency');
  const numberAt = parts.findIndex((part) => part.type === 'integer');

  return {
    symbol: parts[symbolAt]?.value ?? currency,
    after: symbolAt > numberAt,
    digits: formatter.resolvedOptions().maximumFractionDigits,
  };
}

/**
 * The amount an editor typed, as a number: comma or dot as decimal mark, the last one counts, so "1.250,50" and
 * "1,250.50" are both 1250.5. Undefined for an empty input, null for text that is no amount.
 */
export function parseAmount(text) {
  const compact = String(text ?? '').replace(/[\s  ']/g, '');
  if (compact === '') {
    return undefined;
  }

  const mark = Math.max(compact.lastIndexOf(','), compact.lastIndexOf('.'));
  const normalised = mark === -1
    ? compact
    : `${compact.slice(0, mark).replace(/[.,]/g, '')}.${compact.slice(mark + 1)}`;
  if (!/^-?(\d+\.?\d*|\.\d+)$/.test(normalised)) {
    return null;
  }

  return Number.parseFloat(normalised);
}

/** A stored amount as the editor reads it in an input: "2,50" for 2.5 in Dutch with 2 decimals, no grouping. */
export function amountText(amount, locale, digits) {
  if (typeof amount !== 'number' || !Number.isFinite(amount)) {
    return '';
  }

  return new Intl.NumberFormat(locale, { minimumFractionDigits: digits, maximumFractionDigits: 20, useGrouping: false }).format(amount);
}
