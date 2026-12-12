// The invoice number rule of InvoiceNumberFormat::format() for the live preview in the shop settings; the server
// checks and stores the format, this only shows what it gives.

const PREFIX = /^[A-Za-z0-9/._-]{0,12}$/;
const MIN_DIGITS = 3;
const MAX_DIGITS = 8;

/** "2027-00001" for ({ prefix: '', withYear: true, digits: 5 }, 1, 2027); null while the format is not valid. */
export function invoiceNumber({ prefix = '', withYear = true, digits = 5 }, sequence, year) {
  const width = typeof digits === 'string' && /^\d+$/.test(digits) ? Number(digits) : digits;
  const text = prefix ?? '';
  if (typeof text !== 'string' || !PREFIX.test(text) || !Number.isInteger(width) || width < MIN_DIGITS || width > MAX_DIGITS) {
    return null;
  }

  return `${text}${withYear ? `${year}-` : ''}${String(sequence).padStart(width, '0')}`;
}
