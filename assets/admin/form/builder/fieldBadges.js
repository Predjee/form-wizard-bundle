// Free of React so they run under node --test.

const numberOf = (value) => {
  const number = typeof value === 'string' && value.trim() !== '' ? Number(value) : value;

  return typeof number === 'number' && Number.isFinite(number) && number > 0 ? number : null;
};

/**
 * `price` is the field's price, or the lowest and highest of its options; `rows` is the number of fields each row of a
 * group asks. Prices are the stored decimals in the form's currency.
 */
export function fieldBadges(field) {
  const badges = [];
  if (field?.required === true) {
    badges.push({ kind: 'required' });
  }

  const own = numberOf(field?.price);
  const options = (Array.isArray(field?.options) ? field.options : []).map((option) => numberOf(option?.price)).filter((price) => price !== null);
  if (own !== null) {
    badges.push({ kind: 'price', min: own, max: own });
  } else if (options.length > 0) {
    badges.push({ kind: 'price', min: Math.min(...options), max: Math.max(...options) });
  }

  if (Array.isArray(field?.rowFields)) {
    badges.push({ kind: 'rows', count: field.rowFields.length });
  }

  return badges;
}
