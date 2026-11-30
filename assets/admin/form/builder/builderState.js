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

const EDITABLE_STEP_KEYS = ['title', 'stepInstruction'];

/**
 * Inserts an empty step after the selected one and selects it. `newId` is injected so tests stay deterministic.
 */
export function addStep(state, newId) {
  const position = state.steps.length === 0 ? 0 : state.selectedStep + 1;
  const step = { id: newId, type: 'step', title: '', stepInstruction: '', fields: [] };

  return { ...state, steps: [...state.steps.slice(0, position), step, ...state.steps.slice(position)], selectedStep: position };
}

/**
 * Changes the title or instruction of one step; every other key, including the uuid, stays as it is.
 */
export function updateStep(state, index, key, value) {
  const step = state.steps[index];
  if (!step || !EDITABLE_STEP_KEYS.includes(key)) {
    return state;
  }

  return { ...state, steps: state.steps.map((current, position) => (position === index ? { ...step, [key]: value } : current)) };
}

/**
 * Moves a step to another position; the selection stays on the step that was selected.
 */
export function moveStep(state, from, to) {
  const count = state.steps.length;
  if (![from, to].every((index) => Number.isInteger(index) && index >= 0 && index < count) || from === to) {
    return state;
  }

  const selected = state.steps[state.selectedStep];
  const steps = [...state.steps];
  const [moved] = steps.splice(from, 1);
  steps.splice(to, 0, moved);

  return { ...state, steps, selectedStep: Math.max(0, steps.indexOf(selected)) };
}

export function canRemoveStep(state) {
  return state.steps.length > 1;
}

/**
 * Removes a step; a form keeps at least one step, like the block editor (`minOccurs` 1).
 */
export function removeStep(state, index) {
  if (!canRemoveStep(state) || !Number.isInteger(index) || index < 0 || index >= state.steps.length) {
    return state;
  }

  const steps = state.steps.filter((step, position) => position !== index);
  const selected = state.selectedStep > index ? state.selectedStep - 1 : Math.min(state.selectedStep, steps.length - 1);

  return { ...state, steps, selectedStep: selected };
}

/**
 * What deleting a step affects: its number of fields and the labels of the steps, fields and row fields elsewhere
 * whose conditions use one of its fields.
 */
export function stepDeleteImpact(steps, index) {
  const step = steps[index];
  const stepId = typeof step?.id === 'string' && step.id !== '' ? step.id : null;
  const dependents = [];
  const add = (label) => {
    if (label && !dependents.includes(label)) {
      dependents.push(label);
    }
  };

  if (stepId !== null) {
    steps.forEach((other, position) => {
      if (position === index) {
        return;
      }
      if (usesStep(other?.conditions, stepId)) {
        add(stepTitle(other) || String(position + 1));
      }
      fieldsOf(other).forEach((field) => {
        const fieldLabel = textOf(field?.label) || textOf(field?.name);
        if (usesStep(field?.conditions, stepId) || optionsUseStep(field, stepId)) {
          add(fieldLabel);
        }
        (Array.isArray(field?.rowFields) ? field.rowFields : []).forEach((rowField) => {
          if (usesStep(rowField?.conditions, stepId) || optionsUseStep(rowField, stepId)) {
            add(textOf(rowField?.label) || textOf(rowField?.name) || fieldLabel);
          }
        });
      });
    });
  }

  return { fields: fieldsOf(step).length, dependents };
}

function usesStep(conditions, stepId) {
  return Array.isArray(conditions?.rules) && conditions.rules.some((rule) => rule?.field?.step === stepId);
}

function optionsUseStep(field, stepId) {
  return Array.isArray(field?.options) && field.options.some((option) => usesStep(option?.conditions, stepId));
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
