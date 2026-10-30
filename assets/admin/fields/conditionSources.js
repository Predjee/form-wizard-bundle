// Pure helpers for the condition builder; kept free of Sulu imports so they run under node --test.

const CONDITIONS_PATH = /^\/steps\/(\d+)(?:\/fields\/(\d+))?\/conditions$/;

export const VALUE_INPUT = {
  is: 'single',
  is_not: 'single',
  is_one_of: 'multiple',
  is_none_of: 'multiple',
  greater_than: 'single',
  less_than: 'single',
};

export function emptyRule() {
  return { field: null, operator: null, value: null };
}

export function locate(dataPath) {
  const match = CONDITIONS_PATH.exec(dataPath ?? '');
  if (!match) {
    return null;
  }

  return { step: Number(match[1]), field: match[2] === undefined ? null : Number(match[2]) };
}

export function sourceKey(reference) {
  return reference ? `${reference.step}::${reference.name}` : '';
}

// Conditions may only point at top-level fields that come earlier in the form.
export function earlierSources(steps, location) {
  if (!Array.isArray(steps) || !location) {
    return [];
  }

  return steps.slice(0, location.step + 1).flatMap((step, stepIndex) => {
    if (!step?.id) {
      return [];
    }

    const fields = Array.isArray(step.fields) ? step.fields : [];
    const limit = stepIndex < location.step ? fields.length : (location.field ?? 0);
    const sources = fields
      .slice(0, limit)
      .filter((field) => field && typeof field.name === 'string' && field.name.trim() !== '')
      .map((field) => ({
        key: sourceKey({ step: step.id, name: field.name }),
        reference: { step: step.id, name: field.name },
        label: field.label || field.name,
        type: field.type,
        data: field,
      }));

    return sources.length > 0 ? [{ stepIndex, title: step.title || '', sources }] : [];
  });
}

export function optionsOf(source, valueKind, labels) {
  if (valueKind === 'yes_no') {
    return [
      { value: '1', label: source.data.yesLabel || labels.yes },
      { value: '0', label: source.data.noLabel || labels.no },
    ];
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
    const known = new Set(optionsOf(source, valueKind, labels).map((option) => option.value));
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
