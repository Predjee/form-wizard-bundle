// Pure logic behind the VAT rates of the shop settings (ADR 021), mirroring TaxRatePercentage and the date rule of
// AddTaxRateMessageHandler so the admin refuses what the server refuses.

const MAX_BASIS_POINTS = 10000;

/** "21", "5.5" or "5,5" as basis points, or `null` for anything but 0 to 100% with at most two decimals. */
export function toBasisPoints(percentage) {
  const text = typeof percentage === 'number' && Number.isInteger(percentage) ? String(percentage) : percentage;
  const match = typeof text === 'string' ? /^(\d{1,3})(?:[.,](\d{1,2}))?$/.exec(text.trim()) : null;
  if (match === null) {
    return null;
  }

  const basisPoints = Number(match[1]) * 100 + Number((match[2] ?? '').padEnd(2, '0'));

  return basisPoints <= MAX_BASIS_POINTS ? basisPoints : null;
}

/** A local date as `YYYY-MM-DD`, the format of the server and of `<input type="date">`. */
export function isoDate(date) {
  const pad = (value) => String(value).padStart(2, '0');

  return `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}`;
}

/** A start date is a real `YYYY-MM-DD` date from today on: an earlier one would rewrite what applied then. */
export function isValidStartDate(value, today) {
  if (typeof value !== 'string' || !/^\d{4}-\d{2}-\d{2}$/.test(value)) {
    return false;
  }
  const [year, month, day] = value.split('-').map(Number);
  const date = new Date(year, month - 1, day);

  return isoDate(date) === value && value >= isoDate(today);
}

/** The server's rates payload, with anything malformed left out. */
export function ratesOf(data) {
  const row = (rate) => (rate !== null && typeof rate === 'object' && typeof rate.rate === 'string' && typeof rate.since === 'string'
    ? { id: Number.isInteger(rate.id) ? rate.id : null, rate: rate.rate, since: rate.since, setByYou: rate.setByYou === true, removable: rate.removable === true }
    : null);
  const categories = Array.isArray(data?.categories) ? data.categories : [];
  const types = Array.isArray(data?.types) ? data.types : [];

  return {
    country: typeof data?.country === 'string' ? data.country : '',
    canEdit: data?.canEdit === true,
    categories: categories
      .filter((entry) => typeof entry?.category === 'string')
      .map((entry) => ({
        category: entry.category,
        current: row(entry.current),
        upcoming: (Array.isArray(entry.upcoming) ? entry.upcoming : []).map(row).filter((rate) => rate !== null),
      })),
    types: types
      .filter((type) => typeof type?.category === 'string')
      .map((type) => ({ category: type.category, suggestion: typeof type.suggestion === 'string' ? type.suggestion : null })),
  };
}

/** The rate a new entry of this type starts from (ADR 026): the one in force today, or empty for a type without one. */
export function suggestedRate(types, category) {
  return types.find((type) => type.category === category)?.suggestion ?? '';
}
