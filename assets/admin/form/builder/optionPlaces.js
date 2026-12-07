// Where an option's capacity setting sits in the builder data, and the places of that option in the answer of
// /admin/api/hive/forms/{id}/option-places. Plain functions, so node tests cover them.

const CAPACITY_PATH = /^(.*\/fields\/\d+)\/options\/(\d+)\/capacity$/;

/** The paths of the field and the option a capacity setting belongs to, or null for any other setting. */
export function optionPaths(dataPath) {
  const match = typeof dataPath === 'string' ? CAPACITY_PATH.exec(dataPath) : null;
  if (!match || match[1].includes('/rowFields/')) {
    return null;
  }

  return { field: match[1], option: `${match[1]}/options/${match[2]}` };
}

/**
 * `{ taken, waiting, capacity }` of one option, or null while the option is new, unsaved or without places. The
 * capacity is the one in the setting, so the line follows what the editor types.
 */
export function placesOf(usage, field, option, capacity) {
  const max = typeof capacity === 'string' && /^\d+$/.test(capacity) ? Number(capacity) : capacity;
  if (!Number.isInteger(max) || max < 0 || typeof field?.id !== 'string' || option?.value === undefined || option?.value === null) {
    return null;
  }
  const places = usage?.fields?.[field.id]?.[String(option.value)];
  if (!places) {
    return null;
  }

  return { taken: places.taken, waiting: places.waiting, capacity: max };
}
