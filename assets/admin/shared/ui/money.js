// Amounts arrive as integer minor units (cents) with the server's currency and locale; no float ever holds money.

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
