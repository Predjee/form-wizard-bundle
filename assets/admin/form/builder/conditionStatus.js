// Condition badges of the visual form builder. Uses the condition builder's own helpers, so the builder judges a
// rule exactly like the settings panel does: no second condition format or evaluator.
import { VALUE_INPUT, optionsOf, ruleIssue, sourceKey, walkConditionOwners } from '../conditionSources.js';

const BROKEN_ISSUES = ['missing_field', 'missing_option'];
const NO_LABELS = { yes: '', no: '' };

/**
 * The per-type operators and value kinds the condition fields carry as their `field_types` option.
 */
export function conditionFieldTypes(types) {
  try {
    const parsed = JSON.parse(types?.step?.form?.conditions?.options?.field_types?.value ?? '{}');

    return parsed && typeof parsed === 'object' ? parsed : {};
  } catch {
    return {};
  }
}

const statusKey = (step, field, row, option) => `${step}/${field ?? ''}/${row ?? ''}/${option ?? ''}`;

/**
 * The condition status of every step, field, option and row field, computed in one pass over `steps`.
 * `of(step, field, row, option)` is `null` without conditions; otherwise whether a rule points to a field or option
 * that no longer exists among the earlier fields, how the rules combine and the complete rules in words. `field` is
 * `null` for a step's own conditions, `row` the position of a row field inside the group at `field`, `option` the
 * position of an option. `labels` name the yes and no of a yes/no field.
 */
export function conditionStatuses(steps, fieldTypes, labels = NO_LABELS) {
  const statuses = new Map();

  // A step's conditions may use the fields of earlier steps only.
  walkConditionOwners(steps, fieldTypes, (owner, location, sourcesByKey) => {
    const rules = Array.isArray(owner?.conditions?.rules) ? owner.conditions.rules : [];
    if (rules.length === 0) {
      return;
    }

    const issues = rules.map((rule) => ruleIssue(rule ?? {}, sourcesByKey, fieldTypes ?? {}, labels));
    statuses.set(statusKey(location.step, location.field, location.row, location.option), {
      broken: issues.some((issue) => BROKEN_ISSUES.includes(issue)),
      match: owner.conditions.match === 'any' ? 'any' : 'all',
      rules: rules.filter((rule, index) => issues[index] === null).map((rule) => readableRule(rule, sourcesByKey, fieldTypes ?? {}, labels)),
    });
  });

  return {
    of: (step, field = null, row = null, option = null) => statuses.get(statusKey(step, field, row, option)) ?? null,
  };
}

// A complete rule as the editor chose it: the field's label, the operator and the labels of the chosen values.
function readableRule(rule, sourcesByKey, fieldTypes, labels) {
  const source = sourcesByKey.get(sourceKey(rule.field));
  const input = VALUE_INPUT[rule.operator];
  const values = input === 'multiple' ? rule.value : (input ? [rule.value] : []);
  const valueKind = fieldTypes[source.type]?.values;
  const named = new Map(optionsOf(source, valueKind, labels, fieldTypes[source.type]?.choices).map((option) => [option.value, option.label]));

  return {
    field: source.label,
    operator: rule.operator,
    values: values.map((value) => named.get(String(value)) ?? String(value)),
  };
}

/**
 * The complete rules of a status as one readable phrase, "Distance is 10 km or 15 km and Age is filled in", or null
 * when no rule is complete. `words` brings the translated `operator(key)`, the `joiner` per match and `list(values)`.
 */
export function conditionPhrase(status, words) {
  if (!status || status.rules.length === 0) {
    return null;
  }

  return status.rules
    .map((rule) => [rule.field, words.operator(rule.operator), rule.values.length > 0 ? words.list(rule.values) : null].filter(Boolean).join(' '))
    .join(` ${words.joiner[status.match]} `);
}
