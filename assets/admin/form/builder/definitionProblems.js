// Problems of the visual builder's `steps` value that the editor can fix before saving (FW-910). Plain functions,
// so node tests cover them. They only warn: the server stays the authority (WizardDefinitionValidator for the same
// checks, FormStructureSynchronizer for what cannot be stored).
import { earlierSources, ruleIssue, sourceKey } from '../conditionSources.js';
import { fieldsOf, rowFieldsOf } from './builderState.js';
import { rowFieldsSchema } from './builderRows.js';

const BROKEN_ISSUES = ['missing_field', 'missing_option'];
const OPPOSITES = [['is_filled', 'is_empty'], ['is_checked', 'is_not_checked']];

const textOf = (value) => (typeof value === 'string' ? value.trim() : '');
const rulesOf = (conditions) => (Array.isArray(conditions?.rules) ? conditions.rules : []);

/**
 * Every problem in stored order as `{ kind, step, field, row, option, name }`: `step`, `field`, `row` and `option`
 * are positions (`null` when the problem is about the part above), `name` is the duplicated name.
 */
export function definitionProblems(steps, types, fieldTypes) {
  const list = Array.isArray(steps) ? steps : [];

  return list.flatMap((step, stepIndex) => {
    const problems = [];
    const add = (kind, field = null, row = null, extra = {}) =>
      problems.push({ kind, step: stepIndex, field, row, option: null, name: null, ...extra });
    const fields = fieldsOf(step);

    if (fields.length === 0) {
      add('empty_step');
    }
    if (hasBrokenRule(step?.conditions, list, { step: stepIndex, field: 0, row: null }, fieldTypes)) {
      add('broken_condition');
    }
    duplicateNames(fields).forEach((index) => add('duplicate_name', index, null, { name: textOf(fields[index]?.name) }));

    fields.forEach((field, fieldIndex) => {
      const location = { step: stepIndex, field: fieldIndex, row: null };
      fieldProblems(field, list, location, fieldTypes).forEach(([kind, extra]) => add(kind, fieldIndex, null, extra));

      if (!rowFieldsSchema(types, field?.type)) {
        return;
      }
      const rows = rowFieldsOf(field);
      if (rows.length === 0) {
        add('empty_group', fieldIndex);
      }
      duplicateNames(rows).forEach((row) => add('duplicate_name', fieldIndex, row, { name: textOf(rows[row]?.name) }));
      rows.forEach((row, rowIndex) => {
        fieldProblems(row, list, { ...location, row: rowIndex }, fieldTypes).forEach(([kind, extra]) => add(kind, fieldIndex, rowIndex, extra));
      });
    });

    return problems;
  });
}

function fieldProblems(field, steps, location, fieldTypes) {
  const problems = [];
  if (textOf(field?.label) === '') {
    problems.push(['missing_label', {}]);
  }

  const broken = hasBrokenRule(field?.conditions, steps, location, fieldTypes);
  if (broken) {
    problems.push(['broken_condition', {}]);
  } else if (field?.required === true && rulesContradict(field?.conditions)) {
    problems.push(['never_visible', {}]);
  }

  (Array.isArray(field?.options) ? field.options : []).forEach((option, optionIndex) => {
    if (hasBrokenRule(option?.conditions, steps, location, fieldTypes)) {
      problems.push(['broken_option_condition', { option: optionIndex }]);
    }
  });

  return problems;
}

function hasBrokenRule(conditions, steps, location, fieldTypes) {
  const rules = rulesOf(conditions);
  if (rules.length === 0) {
    return false;
  }

  const sources = earlierSources(steps, { ...location, option: false }, fieldTypes);
  const sourcesByKey = new Map(sources.flatMap((group) => group.sources.map((source) => [sourceKey(source.reference), source])));

  return rules.some((rule) => BROKEN_ISSUES.includes(ruleIssue(rule ?? {}, sourcesByKey, fieldTypes ?? {}, { yes: '', no: '' })));
}

// Later fields that reuse a name, like the server's per-step (and per-group) name check.
function duplicateNames(fields) {
  const seen = new Set();

  return fields.flatMap((field, index) => {
    const name = textOf(field?.name);
    if (name === '') {
      return [];
    }
    if (seen.has(name)) {
      return [index];
    }
    seen.add(name);

    return [];
  });
}

/**
 * Whether "all" rules ask the impossible of one field, such as "is A" and "is B", so what they show stays hidden.
 * Mirrors ContradictoryConditions on the server.
 */
export function rulesContradict(conditions) {
  if ((conditions?.match ?? 'all') !== 'all') {
    return false;
  }

  const rules = rulesOf(conditions).filter((rule) => rule?.field && rule.operator);

  return rules.some((rule, index) => rules.slice(index + 1).some((other) => pairContradicts(rule, other)));
}

function pairContradicts(a, b) {
  if (sourceKey(a.field) !== sourceKey(b.field)) {
    return false;
  }
  if (OPPOSITES.some(([x, y]) => (a.operator === x && b.operator === y) || (a.operator === y && b.operator === x))) {
    return true;
  }
  if (!isScalar(a.value) || !isScalar(b.value)) {
    return false;
  }

  const same = String(a.value) === String(b.value);
  if (a.operator === 'is' && b.operator === 'is') {
    return !same;
  }

  return ((a.operator === 'is' && b.operator === 'is_not') || (a.operator === 'is_not' && b.operator === 'is')) && same;
}

const isScalar = (value) => ['string', 'number', 'boolean'].includes(typeof value);

/**
 * The problem a rejected save reports: its message and, when the server named one, the positions of the step, field
 * and row field it belongs to in `steps`. `null` for anything that is not a server message, such as Sulu's own
 * "changed by someone else" answer.
 */
export function serverProblem(error, steps) {
  const message = textOf(error?.detail) || textOf(error?.message);
  if (message === '' || error?.code !== undefined) {
    return null;
  }

  const list = Array.isArray(steps) ? steps : [];
  const location = error.location ?? {};
  const stepIndex = location.step ? list.findIndex((step) => step?.id === location.step) : -1;
  const fieldIndex = stepIndex >= 0 && location.field ? fieldsOf(list[stepIndex]).findIndex((field) => field?.id === location.field) : -1;
  const rows = fieldIndex >= 0 ? rowFieldsOf(fieldsOf(list[stepIndex])[fieldIndex]) : [];
  const row = Number.isInteger(location.row) && location.row < rows.length ? location.row : null;

  return {
    kind: 'server',
    message,
    step: stepIndex >= 0 ? stepIndex : null,
    field: fieldIndex >= 0 ? fieldIndex : null,
    row,
    option: null,
    name: null,
  };
}
