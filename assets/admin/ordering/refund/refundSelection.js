// The browser only chooses rows and quantities; every amount comes from the server, which works it out again when the
// refund is made.

export const Mode = Object.freeze({ ALL: 'all', PART: 'part' });

export function refundableLines(options) {
  const lines = Array.isArray(options?.lines) ? options.lines : [];

  return lines.filter((line) => Number.isInteger(line?.key) && Number.isInteger(line.left) && line.left > 0 && typeof line.label === 'string');
}

export const initialSelection = () => ({ mode: Mode.ALL, quantities: {} });

/** A whole number from 0 up to what is left; anything else is null. */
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

/** `null` while nothing is chosen. */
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

/** So the dialog can show it before anything is chosen. */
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

/** So a slow answer for an older selection never replaces the amount for the current one. */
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
 * A retry after a failure or a double request refunds once. 32 hex digits pass the server's key rule; getRandomValues
 * also works where randomUUID needs https.
 */
export function newIdempotencyKey(random = globalThis.crypto) {
  const bytes = random.getRandomValues(new Uint8Array(16));

  return [...bytes].map((byte) => byte.toString(16).padStart(2, '0')).join('');
}
