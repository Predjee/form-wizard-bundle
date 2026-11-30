// Condition badges of the visual form builder. Uses the condition builder's own helpers, so the builder judges a
// rule exactly like the settings panel does (ADR 011: no second condition format or evaluator).
import { earlierSources, ruleIssue, sourceKey } from '../conditionSources.js';

const BROKEN_ISSUES = ['missing_field', 'missing_option'];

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

/**
 * `null` without conditions; otherwise whether a rule points to a field or option that no longer exists among the
 * earlier fields. `field` is the position in the step, or `null` for the step's own conditions; `row` is the position
 * of a row field inside the group at `field`.
 */
export function conditionStatus(steps, step, field, fieldTypes, row = null) {
  const fieldOwner = field === null ? steps?.[step] : steps?.[step]?.fields?.[field];
  const owner = row === null ? fieldOwner : fieldOwner?.rowFields?.[row];
  const rules = Array.isArray(owner?.conditions?.rules) ? owner.conditions.rules : [];
  if (rules.length === 0) {
    return null;
  }

  // A step's conditions may use the fields of earlier steps only, like the block editor's `/steps/i/conditions`.
  const sources = earlierSources(steps, { step, field: field ?? 0, row, option: false }, fieldTypes);
  const sourcesByKey = new Map(sources.flatMap((group) => group.sources.map((source) => [sourceKey(source.reference), source])));

  return { broken: rules.some((rule) => BROKEN_ISSUES.includes(ruleIssue(rule ?? {}, sourcesByKey, fieldTypes, { yes: '', no: '' }))) };
}
