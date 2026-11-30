// Settings panel of the visual form builder (ADR 014). The panel renders the field type's own Sulu form metadata,
// so custom field types are editable without builder code; this module only picks and groups its entries.

export const SETTINGS_GROUPS = ['general', 'options', 'visibility', 'mail', 'advanced'];

// Every other entry, including custom properties, VAT and price, goes to `options` in metadata order.
const GROUPED_KEYS = {
  general: ['label', 'required', 'width'],
  visibility: ['conditions'],
  mail: ['includeInAdminMail', 'includeInCustomerMail'],
  advanced: ['name', 'prefillParam', 'prefillLocked'],
};

// `type` is never offered: changing it would invalidate stored answers. A group's row fields are edited on the
// canvas, inside the group's card.
const HIDDEN_KEYS = ['id', 'type', 'rowFields'];

const FULL_WIDTH = 12;

/**
 * The Sulu form metadata of a field type from the steps field's `types`, or `null` for a type that is not
 * registered (its settings are then kept as they are).
 */
export function fieldTypeSchema(types, type) {
  const form = types?.step?.form?.fields?.types?.[type]?.form;

  return form && typeof form === 'object' ? form : null;
}

/**
 * The entries of a field type's form, grouped for the panel. Every entry spans the full width of the narrow
 * panel; empty groups are left out.
 */
export function settingsGroups(schema) {
  const keys = Object.keys(schema ?? {}).filter((key) => !HIDDEN_KEYS.includes(key));
  const known = Object.values(GROUPED_KEYS).flat();

  return SETTINGS_GROUPS
    .map((group) => {
      const groupKeys = group === 'options'
        ? keys.filter((key) => !known.includes(key))
        : GROUPED_KEYS[group].filter((key) => keys.includes(key));

      return { key: group, schema: Object.fromEntries(groupKeys.map((key) => [key, fullWidth(schema[key])])) };
    })
    .filter((group) => Object.keys(group.schema).length > 0);
}

function fullWidth(entry) {
  if (!entry || typeof entry !== 'object') {
    return entry;
  }

  const widened = { ...entry, colSpan: FULL_WIDTH };
  if (entry.items && typeof entry.items === 'object') {
    widened.items = mapValues(entry.items, fullWidth);
  }
  if (entry.types && typeof entry.types === 'object') {
    widened.types = mapValues(entry.types, (type) => (type?.form ? { ...type, form: mapValues(type.form, fullWidth) } : type));
  }

  return widened;
}

function mapValues(object, map) {
  return Object.fromEntries(Object.entries(object).map(([key, value]) => [key, map(value)]));
}
