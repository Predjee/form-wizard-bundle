// A native select only holds strings; options are addressed by position so numbers, booleans and nulls survive.

const PLACEHOLDER_KEY = '';

export function selectEntries(items) {
  const entries = [];
  const sections = (items ?? []).map((item) => {
    if (!Array.isArray(item?.options)) {
      const entry = { ...item, key: String(entries.length) };
      entries.push(entry);

      return entry;
    }

    return {
      label: item.label,
      options: item.options.map((option) => {
        const entry = { ...option, key: String(entries.length) };
        entries.push(entry);

        return entry;
      }),
    };
  });

  return { entries, sections };
}

export function keyOfValue(entries, value) {
  return entries.find((entry) => Object.is(entry.value, value))?.key
    ?? entries.find((entry) => value !== undefined && value !== null && String(entry.value) === String(value))?.key
    ?? PLACEHOLDER_KEY;
}

export function valueOfKey(entries, key) {
  return entries.find((entry) => entry.key === key)?.value;
}
