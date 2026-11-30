// State of the visual form builder (ADR 014). Plain functions without React or Sulu, so node tests cover them.
// The state holds the `steps` value as loaded: steps and fields are the original objects, never rebuilt, so
// keys the builder does not know survive a save unchanged.

const DEFAULT_FIELD_ICON = 'su-pen';

export function load(value) {
  return { steps: Array.isArray(value) ? value : [], selectedStep: 0 };
}

export function save(state) {
  return state.steps;
}

export function selectStep(state, index) {
  if (!Number.isInteger(index) || index < 0 || index >= state.steps.length) {
    return state;
  }

  return { ...state, selectedStep: index };
}

export function selectedStep(state) {
  return state.steps[state.selectedStep] ?? null;
}

export function fieldsOf(step) {
  return Array.isArray(step?.fields) ? step.fields : [];
}

/**
 * Titles of the field types from Sulu's `types` metadata of the steps field: `types.step.form.fields.types`.
 */
export function fieldTypeTitles(types) {
  const fieldTypes = types?.step?.form?.fields?.types ?? {};

  return Object.fromEntries(Object.entries(fieldTypes).map(([key, type]) => [key, type?.title || key]));
}

/**
 * One row per field of a step, in stored order. `key` is stable for React: the uuid, or the position for a
 * field that has none yet.
 */
export function fieldRows(step, typeTitles) {
  return fieldsOf(step).map((field, index) => ({
    key: typeof field?.id === 'string' && field.id !== '' ? field.id : `index-${index}`,
    label: textOf(field?.label) || textOf(field?.name),
    typeLabel: typeTitles[field?.type] ?? textOf(field?.type),
    icon: DEFAULT_FIELD_ICON,
  }));
}

export function stepTitle(step) {
  return textOf(step?.title);
}

function textOf(value) {
  return typeof value === 'string' ? value.trim() : '';
}
