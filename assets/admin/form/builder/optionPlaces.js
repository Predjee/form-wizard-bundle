// Plain functions, so node tests cover them.

const CAPACITY_PATH = /^(.*\/fields\/\d+)(\/rowFields\/\d+)?\/options\/(\d+)\/capacity$/;

/** Null for any other setting. */
export function optionPaths(dataPath) {
  const match = typeof dataPath === 'string' ? CAPACITY_PATH.exec(dataPath) : null;
  if (!match || match[1].includes('/rowFields/')) {
    return null;
  }
  const owner = match[2] ? `${match[1]}${match[2]}` : match[1];

  return { field: match[1], rowField: match[2] ? owner : null, option: `${owner}/options/${match[3]}` };
}

/**
 * Null while the option is new, unsaved or without places. The capacity is the one in the setting, so the line follows
 * what the editor types.
 */
export function placesOf(usage, field, option, capacity, rowField = null) {
  const max = typeof capacity === 'string' && /^\d+$/.test(capacity) ? Number(capacity) : capacity;
  if (!Number.isInteger(max) || max < 0 || typeof field?.id !== 'string' || option?.value === undefined || option?.value === null) {
    return null;
  }
  const options = rowField === null
    ? usage?.fields?.[field.id]
    : (typeof rowField?.name === 'string' ? usage?.rows?.[field.id]?.[rowField.name] : undefined);
  const places = options?.[String(option.value)];
  if (!places) {
    return null;
  }

  return { taken: places.taken, waiting: places.waiting, capacity: max };
}
