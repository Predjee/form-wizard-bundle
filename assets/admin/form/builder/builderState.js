// State of the visual form builder. Plain functions without React or Sulu, so node tests cover them.
// The state holds the `steps` value as loaded: steps and fields are the original objects, never rebuilt, so
// keys the builder does not know survive a save unchanged.

const DEFAULT_FIELD_ICON = 'su-pen';

export function load(value) {
  return { steps: Array.isArray(value) ? value : [], selectedStep: 0, selectedField: null, selectedRow: null };
}

export function save(state) {
  return state.steps;
}

export function selectStep(state, index) {
  if (!Number.isInteger(index) || index < 0 || index >= state.steps.length) {
    return state;
  }

  return index === state.selectedStep ? state : { ...state, selectedStep: index, selectedField: null, selectedRow: null };
}

/**
 * Selects a field of the selected step by position; `null` selects none.
 */
export function selectField(state, index) {
  const valid = index === null || (Number.isInteger(index) && index >= 0 && index < fieldsOf(selectedStep(state)).length);

  if (!valid || index === state.selectedField) {
    return state;
  }

  return { ...state, selectedField: index, selectedRow: null };
}

/**
 * Selects a row field of the selected repeatable group field by position; `null` selects none.
 */
export function selectRow(state, index) {
  const rowCount = rowFieldsOf(fieldsOf(selectedStep(state))[state.selectedField]).length;
  const valid = index === null || (Number.isInteger(index) && index >= 0 && index < rowCount);

  return valid ? { ...state, selectedRow: index } : state;
}

export function selectedStep(state) {
  return state.steps[state.selectedStep] ?? null;
}

const EDITABLE_STEP_KEYS = ['title', 'stepInstruction', 'conditions'];

/**
 * Inserts an empty step after the selected one and selects it. `newId` is injected so tests stay deterministic.
 */
export function addStep(state, newId) {
  const position = state.steps.length === 0 ? 0 : state.selectedStep + 1;
  const step = { id: newId, type: 'step', title: '', stepInstruction: '', fields: [] };

  return { ...state, steps: [...state.steps.slice(0, position), step, ...state.steps.slice(position)], selectedStep: position, selectedField: null };
}

/**
 * Changes the title, instruction or conditions of one step; every other key, including the uuid, stays as it is.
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
 * Removes a step; a form keeps at least one step (`minOccurs` 1).
 */
export function removeStep(state, index) {
  if (!canRemoveStep(state) || !Number.isInteger(index) || index < 0 || index >= state.steps.length) {
    return state;
  }

  const steps = state.steps.filter((step, position) => position !== index);
  const selected = state.selectedStep > index ? state.selectedStep - 1 : Math.min(state.selectedStep, steps.length - 1);

  return { ...state, steps, selectedStep: selected, selectedField: index === state.selectedStep ? null : state.selectedField };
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

export function rowFieldsOf(field) {
  return Array.isArray(field?.rowFields) ? field.rowFields : [];
}

// Mirrors FieldTypePresentationInterface::CATEGORIES; the order is the order of the palette groups.
export const FIELD_TYPE_CATEGORIES = ['basic', 'choice', 'price', 'content', 'advanced'];
const FALLBACK_CATEGORY = 'advanced';
const PRESENTATION_TAG = 'hive_builder';

/**
 * Every field type from Sulu's `types` metadata of the steps field (`types.step.form.fields.types`), with its title and the palette icon and category from the `hive_builder` tag. A type without the
 * tag, or with an unknown category, is listed under "advanced" with the default icon. A type is `offered` unless its tag
 * says otherwise: the palette leaves it out, while a field of that type already on the form keeps its title and icon.
 */
export function fieldTypeCatalog(types) {
  const fieldTypes = types?.step?.form?.fields?.types ?? {};

  return Object.entries(fieldTypes).map(([key, type]) => {
    // Sulu keeps the schema in MobX 4, whose observable arrays fail `Array.isArray`; `Array.from` accepts them.
    const tags = type?.tags && typeof type.tags === 'object' ? Array.from(type.tags) : [];
    const tag = tags.find((candidate) => candidate?.name === PRESENTATION_TAG);
    const icon = textOf(tag?.attributes?.icon);
    const category = textOf(tag?.attributes?.category);

    return {
      key,
      title: textOf(type?.title) || key,
      icon: icon || DEFAULT_FIELD_ICON,
      category: FIELD_TYPE_CATEGORIES.includes(category) ? category : FALLBACK_CATEGORY,
      offered: textOf(tag?.attributes?.offered) !== 'false',
    };
  });
}

/**
 * Whether a field type adds to the price, from the `priced` attribute of its `hive_builder` tag. Row fields of a group
 * use the same field types, so the main catalog answers for them too.
 */
export function isPricedType(types, key) {
  const type = types?.step?.form?.fields?.types?.[key];
  const tags = type?.tags && typeof type.tags === 'object' ? Array.from(type.tags) : [];

  return textOf(tags.find((candidate) => candidate?.name === PRESENTATION_TAG)?.attributes?.priced) === 'true';
}

/**
 * The palette: the offered field types grouped by category in a fixed order, sorted by title within a group, filtered
 * by a search on the title that ignores case and accents. Empty groups are left out.
 */
export function paletteGroups(catalog, query = '') {
  const needle = searchable(query);
  const matches = catalog.filter((type) => type.offered !== false && (needle === '' || searchable(type.title).includes(needle)));

  return FIELD_TYPE_CATEGORIES
    .map((category) => ({
      category,
      types: matches.filter((type) => type.category === category).sort((a, b) => a.title.localeCompare(b.title)),
    }))
    .filter((group) => group.types.length > 0);
}

function searchable(value) {
  return textOf(value).normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase();
}

/**
 * One row per field of a step, in stored order. `key` is stable for React: the uuid, or the position for a
 * field that has none yet.
 */
export function fieldRows(step, catalog) {
  return fieldItems(fieldsOf(step), catalog);
}

/**
 * One row per row field of a repeatable group, like `fieldRows`. Row fields have no uuid, so `key` is the position.
 */
export function rowFieldRows(field, catalog) {
  return fieldItems(rowFieldsOf(field), catalog);
}

function fieldItems(fields, catalog) {
  const typesByKey = Object.fromEntries(catalog.map((type) => [type.key, type]));

  return fields.map((field, index) => ({
    key: typeof field?.id === 'string' && field.id !== '' ? field.id : `index-${index}`,
    label: textOf(field?.label) || textOf(field?.name),
    typeLabel: typesByKey[field?.type]?.title ?? textOf(field?.type),
    icon: typesByKey[field?.type]?.icon ?? DEFAULT_FIELD_ICON,
    category: typesByKey[field?.type]?.category ?? FALLBACK_CATEGORY,
  }));
}

export function stepTitle(step) {
  return textOf(step?.title);
}

function textOf(value) {
  return typeof value === 'string' ? value.trim() : '';
}
