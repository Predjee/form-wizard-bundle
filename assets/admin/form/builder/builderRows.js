// Row field operations of the visual form builder (ADR 014): the fields inside the selected repeatable group.
// Plain functions without React or Sulu, so node tests cover them. Row fields have no uuid; their rules refer to
// each other by name within the row (`@row`), so a name only has to be unique inside its group.

import { fieldsOf, rowFieldsOf } from './builderState.js';
import { uniqueName } from './builderFields.js';
import { nameFromLabel } from './fieldNames.js';

const CURRENT_ROW = '@row';
const LOCKED_ROW_FIELD_KEYS = ['type'];

/**
 * The Sulu form metadata of the row fields of a group type, or `null` for a type without row fields. Its `types`
 * hold only the field types allowed inside a group (`isAllowedInsideRepeatableGroup()`).
 */
export function rowFieldsSchema(types, groupType) {
  const rowFields = types?.step?.form?.fields?.types?.[groupType]?.form?.rowFields;

  return rowFields?.types && typeof rowFields.types === 'object' ? rowFields : null;
}

/**
 * The Sulu form metadata of a row field type inside a group, or `null` when that type is not allowed there.
 */
export function rowFieldTypeSchema(types, groupType, rowType) {
  const form = rowFieldsSchema(types, groupType)?.types?.[rowType]?.form;

  return form && typeof form === 'object' ? form : null;
}

/**
 * The palette entries of the field types allowed inside a group, with the icon and category of the main catalog.
 */
export function rowTypeCatalog(catalog, types, groupType) {
  const allowed = rowFieldsSchema(types, groupType)?.types ?? {};

  return catalog.filter((type) => Object.hasOwn(allowed, type.key));
}

export function selectedGroup(state) {
  return state.selectedField === null ? null : (fieldsOf(state.steps[state.selectedStep])[state.selectedField] ?? null);
}

export function uniqueRowFieldName(group, base) {
  return uniqueName(new Set(rowFieldsOf(group).map(nameOf)), base);
}

/**
 * Adds a row field of `type` below the selected row field, or at the end of the group, and selects it.
 */
export function addRowField(state, type, label) {
  const group = selectedGroup(state);
  if (!group || textOf(type) === '') {
    return state;
  }

  const rowFields = rowFieldsOf(group);
  const position = state.selectedRow === null ? rowFields.length : state.selectedRow + 1;
  const rowField = { type, name: uniqueRowFieldName(group, nameFromLabel(label) || type), label: textOf(label) };

  return { ...withRowFields(state, insertAt(rowFields, position, rowField)), selectedRow: position };
}

/**
 * Moves a row field to another position in its group and selects it. The object is kept, so unknown keys survive.
 */
export function moveRowField(state, from, to) {
  const rowFields = rowFieldsOf(selectedGroup(state));
  if (![from, to].every((index) => Number.isInteger(index) && index >= 0 && index < rowFields.length) || from === to) {
    return state;
  }

  const moved = [...rowFields];
  const [rowField] = moved.splice(from, 1);
  moved.splice(to, 0, rowField);

  return { ...withRowFields(state, moved), selectedRow: to };
}

/**
 * Copies a row field below it with a name that is unique in the group, and selects the copy.
 */
export function duplicateRowField(state, index) {
  const group = selectedGroup(state);
  const rowField = rowFieldsOf(group)[index];
  if (!rowField) {
    return state;
  }

  const copy = structuredClone(rowField);
  copy.name = uniqueRowFieldName(group, `${nameOf(rowField) || textOf(rowField.type)}_copy`);

  return { ...withRowFields(state, insertAt(rowFieldsOf(group), index + 1, copy)), selectedRow: index + 1 };
}

/**
 * Changes one setting of a row field; every other key keeps its value and order, and the type never changes. With
 * `followLabel` a new label also renames a row field whose name was still the one made from its label.
 */
export function updateRowField(state, index, key, value, followLabel = false) {
  const group = selectedGroup(state);
  const rowFields = rowFieldsOf(group);
  const rowField = rowFields[index];
  if (!rowField || typeof key !== 'string' || key === '' || LOCKED_ROW_FIELD_KEYS.includes(key)) {
    return state;
  }

  const updated = { ...rowField, [key]: value };
  if (key === 'label' && followLabel) {
    const others = { ...group, rowFields: rowFields.filter((other) => other !== rowField) };
    if (nameOf(rowField) === uniqueRowFieldName(others, nameFromLabel(rowField.label) || rowField.type)) {
      updated.name = uniqueRowFieldName(others, nameFromLabel(value) || rowField.type);
    }
  }

  return withRowFields(state, rowFields.map((current, position) => (position === index ? updated : current)));
}

export function removeRowField(state, index) {
  const rowFields = rowFieldsOf(selectedGroup(state));
  if (!rowFields[index]) {
    return state;
  }

  return { ...withRowFields(state, rowFields.filter((rowField, position) => position !== index)), selectedRow: null };
}

/**
 * The labels of the other row fields in the group whose rules, or whose options' rules, use the row field.
 */
export function rowFieldDeleteImpact(group, index) {
  const name = nameOf(rowFieldsOf(group)[index]);
  if (name === '') {
    return [];
  }

  const usesIt = (conditions) => Array.isArray(conditions?.rules)
    && conditions.rules.some((rule) => rule?.field?.step === CURRENT_ROW && rule?.field?.name === name);

  return [...new Set(rowFieldsOf(group)
    .filter((rowField, position) => position !== index)
    .filter((rowField) => usesIt(rowField?.conditions) || (Array.isArray(rowField?.options) && rowField.options.some((option) => usesIt(option?.conditions))))
    .map((rowField) => textOf(rowField?.label) || nameOf(rowField))
    .filter(Boolean))];
}

function withRowFields(state, rowFields) {
  const step = state.steps[state.selectedStep];
  const fields = fieldsOf(step).map((field, position) => (position === state.selectedField ? { ...field, rowFields } : field));

  return { ...state, steps: state.steps.map((current, position) => (position === state.selectedStep ? { ...step, fields } : current)) };
}

function insertAt(list, index, item) {
  return [...list.slice(0, index), item, ...list.slice(index)];
}

function nameOf(field) {
  return textOf(field?.name);
}

function textOf(value) {
  return typeof value === 'string' ? value.trim() : '';
}
