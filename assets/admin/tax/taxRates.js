// Mirrors TaxRatePercentage and the date rule of AddTaxRateMessageHandler, so the admin refuses what the server
// refuses.

const PPM_PER_PERCENT = 10000;
const MAX_PPM = 100 * PPM_PER_PERCENT;

/** `null` for anything but 0 to 100% with at most four decimals. */
export function toPpm(percentage) {
  const text = typeof percentage === 'number' && Number.isInteger(percentage) ? String(percentage) : percentage;
  const match = typeof text === 'string' ? /^(\d{1,3})(?:[.,](\d{1,4}))?$/.exec(text.trim()) : null;
  if (match === null) {
    return null;
  }

  const ppm = Number(match[1]) * PPM_PER_PERCENT + Number((match[2] ?? '').padEnd(4, '0'));

  return ppm <= MAX_PPM ? ppm : null;
}

/** The format of the server and of `<input type="date">`. */
export function isoDate(date) {
  const pad = (value) => String(value).padStart(2, '0');

  return `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}`;
}

/** An earlier date would rewrite what applied then. */
export function isValidStartDate(value, today) {
  if (typeof value !== 'string' || !/^\d{4}-\d{2}-\d{2}$/.test(value)) {
    return false;
  }
  const [year, month, day] = value.split('-').map(Number);
  const date = new Date(year, month - 1, day);

  return isoDate(date) === value && value >= isoDate(today);
}

/** Anything malformed is left out. */
export function ratesOf(data) {
  const row = (rate) => (rate !== null && typeof rate === 'object' && typeof rate.rate === 'string' && typeof rate.since === 'string'
    ? { id: Number.isInteger(rate.id) ? rate.id : null, rate: rate.rate, since: rate.since, setByYou: rate.setByYou === true, removable: rate.removable === true }
    : null);
  const categories = Array.isArray(data?.categories) ? data.categories : [];
  const types = Array.isArray(data?.types) ? data.types : [];
  const findings = Array.isArray(data?.findings) ? data.findings : [];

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
    findings: findings.map(findingOf).filter((finding) => finding !== null),
  };
}

const FINDING_KINDS = ['standard_differs', 'standard_ambiguous', 'reduced_not_official'];

/** Anything malformed is left out. */
function findingOf(finding) {
  const text = (value) => typeof value === 'string' && value !== '';
  if (!text(finding?.country) || !text(finding.category) || !FINDING_KINDS.includes(finding.kind)
    || !text(finding.appliesOn) || !text(finding.startsOn) || !Array.isArray(finding.official) || !finding.official.every(text)) {
    return null;
  }

  return {
    id: Number.isInteger(finding.id) ? finding.id : null,
    country: finding.country,
    category: finding.category,
    kind: finding.kind,
    appliesOn: finding.appliesOn,
    startsOn: finding.startsOn,
    official: finding.official,
    yours: text(finding.yours) ? finding.yours : null,
    canBeAdded: finding.canBeAdded === true && finding.official.length === 1,
  };
}

/** The official one, from the day it can start. */
export function rateFromFinding(finding) {
  return { country: finding.country, category: finding.category, rate: finding.official[0], validFrom: finding.startsOn };
}

/** Empty for a type without one. */
export function suggestedRate(types, category) {
  return types.find((type) => type.category === category)?.suggestion ?? '';
}
