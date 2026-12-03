import { isSatisfied } from './condition_rules.js';

/**
 * Visibility of the later steps, in order. A hidden step's answers no longer count for the steps after it,
 * the same cascade the server applies.
 *
 * @param {Array<{ uuid: string, conditions: object }>} steps
 * @param {Record<string, Record<string, unknown>>} answers live answers of the current step
 * @returns {Map<string, boolean>}
 */
export function laterStepVisibility(steps, answers) {
  const hidden = new Set();
  const visibility = new Map();

  for (const { uuid, conditions } of steps) {
    const context = { ...answers };
    Object.entries(conditions.external ?? {}).forEach(([step, fields]) => {
      if (!hidden.has(step)) {
        context[step] = { ...fields, ...(context[step] ?? {}) };
      }
    });

    const visible = isSatisfied(conditions, context);
    if (!visible) {
      hidden.add(uuid);
    }
    visibility.set(uuid, visible);
  }

  return visibility;
}
