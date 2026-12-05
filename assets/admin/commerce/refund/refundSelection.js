// Pure logic behind the refund dialog (FW-990b). The browser only chooses rows and quantities; every amount comes
// from the server, which works it out again when the refund is made.

export const Mode = Object.freeze({ ALL: 'all', PART: 'part' });

/** The rows of the order something can still be refunded of. */
export function refundableLines(options) {
  const lines = Array.isArray(options?.lines) ? options.lines : [];

  return lines.filter((line) => Number.isInteger(line?.key) && Number.isInteger(line.left) && line.left > 0 && typeof line.label === 'string');
}

export const initialSelection = () => ({ mode: Mode.ALL, quantities: {} });

/** A typed quantity as a whole number from 0 to what is left of the row. */
export function clampQuantity(value, left) {
  const number = Math.trunc(Number(value));
  if (!Number.isFinite(number) || number < 0) {
    return 0;
  }

  return Math.min(number, left);
}

export function withQuantity(selection, line, value) {
  return { ...selection, quantities: { ...selection.quantities, [line.key]: clampQuantity(value, line.left) } };
}

/** What is posted: null for everything that is left, otherwise the quantity per row, without the rows left at 0. */
export function selectedQuantities(selection, lines) {
  if (selection.mode === Mode.ALL) {
    return null;
  }

  const quantities = {};
  for (const line of lines) {
    const quantity = clampQuantity(selection.quantities[line.key] ?? 0, line.left);
    if (quantity > 0) {
      quantities[line.key] = quantity;
    }
  }

  return quantities;
}

export function hasSelection(selection, lines) {
  const quantities = selectedQuantities(selection, lines);

  return quantities === null || Object.keys(quantities).length > 0;
}

/** The query string of the preview endpoint: empty for everything that is left. */
export function previewQuery(quantities) {
  if (quantities === null) {
    return '';
  }
  const query = new URLSearchParams();
  for (const [key, quantity] of Object.entries(quantities)) {
    query.append(`quantities[${key}]`, String(quantity));
  }

  return query.toString();
}

/**
 * Hands out a number per preview request and tells whether an answer belongs to the newest one, so a slow answer for
 * an older selection never replaces the amount of the current one.
 */
export function createLatest() {
  let latest = 0;

  return {
    next: () => {
      latest += 1;
      return latest;
    },
    isLatest: (ticket) => ticket === latest,
  };
}

/**
 * One key per dialog: a retry after a failure, or a double request, refunds once. 32 hex digits, which the server's
 * key rule (letters, digits and dashes) accepts; getRandomValues also works where randomUUID needs https.
 */
export function newIdempotencyKey(random = globalThis.crypto) {
  const bytes = random.getRandomValues(new Uint8Array(16));

  return [...bytes].map((byte) => byte.toString(16).padStart(2, '0')).join('');
}
