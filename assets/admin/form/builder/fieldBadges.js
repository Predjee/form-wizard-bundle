// The badges on a field card in the builder; kept free of React so they run under node --test.

const numberOf = (value) => {
  const number = typeof value === 'string' && value.trim() !== '' ? Number(value) : value;

  return typeof number === 'number' && Number.isFinite(number) && number > 0 ? number : null;
};

/**
 * What a field card shows besides its label: `required`, its `price` (the price of the field, or the lowest and
 * highest price of its options) and, for a group, the number of `rows` fields each row asks for. Prices are the
 * stored decimals in the form's currency.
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
