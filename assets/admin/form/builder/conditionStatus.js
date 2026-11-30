// Condition badges of the visual form builder. Uses the condition builder's own helpers, so the builder judges a
// rule exactly like the settings panel does (ADR 011: no second condition format or evaluator).
import { ruleIssue, walkConditionOwners } from '../conditionSources.js';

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
 * that no longer exists among the earlier fields. `field` is `null` for a step's own conditions, `row` the position
 * of a row field inside the group at `field`, `option` the position of an option.
 */
export function conditionStatuses(steps, fieldTypes) {
  const statuses = new Map();

  // A step's conditions may use the fields of earlier steps only, like the block editor's `/steps/i/conditions`.
  walkConditionOwners(steps, fieldTypes, (owner, location, sourcesByKey) => {
    const rules = Array.isArray(owner?.conditions?.rules) ? owner.conditions.rules : [];
    if (rules.length === 0) {
      return;
    }

    const broken = rules.some((rule) => BROKEN_ISSUES.includes(ruleIssue(rule ?? {}, sourcesByKey, fieldTypes ?? {}, NO_LABELS)));
    statuses.set(statusKey(location.step, location.field, location.row, location.option), { broken });
  });

  return {
    of: (step, field = null, row = null, option = null) => statuses.get(statusKey(step, field, row, option)) ?? null,
  };
}
