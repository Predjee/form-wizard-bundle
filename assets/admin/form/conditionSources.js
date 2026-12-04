// Pure helpers for the condition builder; kept free of Sulu imports so they run under node --test.

const CONDITIONS_PATH = /^\/steps\/(\d+)(?:\/fields\/(\d+)(?:\/rowFields\/(\d+))?(\/options\/\d+)?)?\/conditions$/;
const CURRENT_ROW = '@row';

export const VALUE_INPUT = {
  is: 'single',
  is_not: 'single',
  is_one_of: 'multiple',
  is_none_of: 'multiple',
  greater_than: 'single',
  less_than: 'single',
  contains: 'single',
};

export function emptyRule() {
  return { field: null, operator: null, value: null };
}

// Mail rules are evaluated after the form is finished, so they may use every field.
const MAIL_CONDITIONS_PATH = /^\/(receivers|customerTextBlocks)\/\d+\/conditions$/;

export function locate(dataPath) {
  if (MAIL_CONDITIONS_PATH.test(dataPath ?? '')) {
    return { step: Number.MAX_SAFE_INTEGER, field: null, row: null, option: false };
  }

  const match = CONDITIONS_PATH.exec(dataPath ?? '');
  if (!match) {
    return null;
  }

  return {
    step: Number(match[1]),
    field: match[2] === undefined ? null : Number(match[2]),
    row: match[3] === undefined ? null : Number(match[3]),
    option: match[4] !== undefined,
  };
}

export function sourceKey(reference) {
  return reference ? `${reference.step}::${reference.name}` : '';
}

const toSource = (stepId, field) => ({
  key: sourceKey({ step: stepId, name: field.name }),
  reference: { step: stepId, name: field.name },
  label: field.label || field.name,
  type: field.type,
  data: field,
});

const isNamed = (field) => field && typeof field.name === 'string' && field.name.trim() !== '';

// Display-only types (text blocks) have no operators, so they cannot be used in a rule.
const usableIn = (fieldTypes) => (field) =>
  isNamed(field) && (!fieldTypes || !fieldTypes[field.type] || fieldTypes[field.type].operators.length > 0);

// Conditions may only point at fields that come earlier: earlier top-level fields and, inside a
// repeatable group row, earlier fields of the same row.
export function earlierSources(steps, location, fieldTypes = null) {
  if (!Array.isArray(steps) || !location) {
    return [];
  }

  const groups = outerSources(steps, location, fieldTypes);
  if (location.row === null || location.row === undefined) {
    return groups;
  }

  const rowFields = steps[location.step]?.fields?.[location.field]?.rowFields;
  const sources = (Array.isArray(rowFields) ? rowFields : []).slice(0, location.row).filter(usableIn(fieldTypes)).map((field) => toSource(CURRENT_ROW, field));

  return sources.length > 0 ? [...groups, { stepIndex: location.step, title: '', row: true, sources }] : groups;
}

function outerSources(steps, location, fieldTypes) {
  return steps.slice(0, location.step + 1).flatMap((step, stepIndex) => {
    if (!step?.id) {
      return [];
    }

    const fields = Array.isArray(step.fields) ? step.fields : [];
    const limit = stepIndex < location.step ? fields.length : (location.field ?? 0);
    const sources = fields.slice(0, limit).filter(usableIn(fieldTypes)).map((field) => toSource(step.id, field));

    return sources.length > 0 ? [{ stepIndex, title: step.title || '', sources }] : [];
  });
}

/**
 * Calls `visit(owner, location, sourcesByKey)` for every step, field, option, row field and row field option in
 * stored order. `sourcesByKey` answers `get(key)` exactly like a map of `earlierSources(steps, location)` would, but
 * the walk visits every field once instead of once per location (FW-914). It is only valid during the call.
 */
export function walkConditionOwners(steps, fieldTypes, visit) {
  if (!Array.isArray(steps)) {
    return;
  }

  const usable = usableIn(fieldTypes);
  const outer = new Map();
  const add = (sources, stepId, field) => {
    if (usable(field)) {
      const source = toSource(stepId, field);
      sources.set(source.key, source);
    }
  };

  steps.forEach((step, stepIndex) => {
    visit(step, { step: stepIndex, field: null, row: null, option: null }, outer);

    const fields = Array.isArray(step?.fields) ? step.fields : [];
    fields.forEach((field, fieldIndex) => {
      visitWithOptions(field, { step: stepIndex, field: fieldIndex, row: null }, outer, visit);

      const rows = new Map();
      const inRow = { get: (key) => (rows.has(key) ? rows.get(key) : outer.get(key)) };
      (Array.isArray(field?.rowFields) ? field.rowFields : []).forEach((rowField, rowIndex) => {
        visitWithOptions(rowField, { step: stepIndex, field: fieldIndex, row: rowIndex }, inRow, visit);
        add(rows, CURRENT_ROW, rowField);
      });

      if (step?.id) {
        add(outer, step.id, field);
      }
    });
  });
}

function visitWithOptions(field, location, sourcesByKey, visit) {
  visit(field, { ...location, option: null }, sourcesByKey);
  (Array.isArray(field?.options) ? field.options : []).forEach((option, optionIndex) => {
    visit(option, { ...location, option: optionIndex }, sourcesByKey);
  });
}

// `choices` are the values a field type brings itself (only country codes so far), named in the admin language.
export function optionsOf(source, valueKind, labels, choices = null) {
  if (valueKind === 'yes_no') {
    return [
      { value: '1', label: source.data.yesLabel || labels.yes },
      { value: '0', label: source.data.noLabel || labels.no },
    ];
  }

  if (valueKind === 'options' && Array.isArray(choices)) {
    return choices.map((value) => ({ value, label: regionName(value) }));
  }

  if (valueKind !== 'options' || !Array.isArray(source.data.options)) {
    return [];
  }

  return source.data.options
    .filter((option) => option && option.value !== undefined && option.value !== null && String(option.value) !== '')
    .map((option) => ({ value: String(option.value), label: option.label || String(option.value) }));
}

export function ruleIssue(rule, sourcesByKey, fieldTypes, labels) {
  if (!rule.field || !rule.operator) {
    return 'incomplete';
  }

  const source = sourcesByKey.get(sourceKey(rule.field));
  if (!source) {
    return 'missing_field';
  }

  const input = VALUE_INPUT[rule.operator];
  if (!input) {
    return null;
  }

  const values = input === 'multiple' ? (Array.isArray(rule.value) ? rule.value : []) : [rule.value];
  if (values.length === 0 || values.some((value) => value === null || value === undefined || String(value).trim() === '')) {
    return 'incomplete';
  }

  const valueKind = fieldTypes[source.type]?.values;
  if (valueKind === 'options' || valueKind === 'yes_no') {
    const known = new Set(optionsOf(source, valueKind, labels, fieldTypes[source.type]?.choices).map((option) => option.value));
    if (values.some((value) => !known.has(String(value)))) {
      return 'missing_option';
    }
  }

  return null;
}

export function canNeverMatch(conditions, issues) {
  const missing = issues.map((issue) => issue === 'missing_field');

  return conditions.match === 'any' ? missing.length > 0 && missing.every(Boolean) : missing.some(Boolean);
}

let regionNames = null;

function regionName(code) {
  try {
    regionNames ??= new Intl.DisplayNames([globalThis.document?.documentElement?.lang || 'en'], { type: 'region' });

    return regionNames.of(code) ?? code;
  } catch {
    return code;
  }
}
