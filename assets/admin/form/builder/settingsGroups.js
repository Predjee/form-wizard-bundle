// Settings panel of the visual form builder. The panel renders the field type's own Sulu form metadata,
// so custom field types are editable without builder code; this module only picks and groups its entries.

export const SETTINGS_GROUPS = ['general', 'options', 'visibility', 'mail', 'advanced'];

// Every other entry, including custom properties, VAT and price, goes to `options` in metadata order.
const GROUPED_KEYS = {
  general: ['label', 'required', 'width'],
  visibility: ['conditions'],
  mail: ['includeInAdminMail', 'includeInCustomerMail'],
  advanced: ['prefillParam', 'prefillLocked'],
};

// `type` is never offered: changing it would invalidate stored answers. `name` is not rendered by Sulu: the builder
// shows its own setting for it under *Advanced*. A group's row fields are edited on the
// canvas, inside the group's card.
const HIDDEN_KEYS = ['id', 'type', 'name', 'rowFields'];

const FULL_WIDTH = 12;

/** Field types of the panel: a checkbox shows as a switch, an amount with the form's currency. */
export const SWITCH_SETTING = 'hive_switch';
export const MONEY_SETTING = 'hive_money';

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
 * panel, checkboxes become switches and amounts get the form's `currency` and the admin `locale`; empty groups are
 * left out. `name` marks the group that shows the builder's own name setting.
 */
export function settingsGroups(schema, { currency, locale } = {}) {
  const shown = (entry) => panelEntry(entry, { currency, locale });
  const keys = Object.keys(schema ?? {}).filter((key) => !HIDDEN_KEYS.includes(key));
  const known = Object.values(GROUPED_KEYS).flat();
  const hasName = Object.hasOwn(schema ?? {}, 'name');

  return SETTINGS_GROUPS
    .map((group) => {
      const groupKeys = group === 'options'
        ? keys.filter((key) => !known.includes(key))
        : GROUPED_KEYS[group].filter((key) => keys.includes(key));

      return {
        key: group,
        name: group === 'advanced' && hasName,
        schema: Object.fromEntries(groupKeys.map((key) => [key, shown(schema[key])])),
      };
    })
    .filter((group) => group.name || Object.keys(group.schema).length > 0);
}

function panelEntry(entry, context) {
  if (!entry || typeof entry !== 'object') {
    return entry;
  }

  const shown = { ...entry, colSpan: FULL_WIDTH };
  const nested = (child) => panelEntry(child, context);
  if (entry.type === 'checkbox') {
    shown.type = SWITCH_SETTING;
  }
  if (entry.type === MONEY_SETTING) {
    shown.options = { ...entry.options, currency: { name: 'currency', value: context.currency }, locale: { name: 'locale', value: context.locale } };
  }
  if (entry.items && typeof entry.items === 'object') {
    shown.items = mapValues(entry.items, nested);
  }
  if (entry.types && typeof entry.types === 'object') {
    shown.types = mapValues(entry.types, (type) => (type?.form ? { ...type, form: mapValues(type.form, nested) } : type));
  }

  return shown;
}

function mapValues(object, map) {
  return Object.fromEntries(Object.entries(object).map(([key, value]) => [key, map(value)]));
}
