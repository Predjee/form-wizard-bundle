/**
 * Where focus goes after the wizard frame rendered a step: the error summary of a failed validation, otherwise
 * the heading of the step.
 *
 * @param {ParentNode} root the rendered frame
 * @returns {HTMLElement|null}
 */
export function stepFocusTarget(root) {
  return root.querySelector('[data-yw-error-summary]') ?? root.querySelector('[data-yw-step-heading]');
}

/**
 * What the live region says for a focus target: "Step x of y: title" for a step heading, nothing for the error
 * summary, which screen readers read on focus.
 *
 * @param {Element|null} target
 * @returns {string}
 */
export function stepAnnouncement(target) {
  return target?.getAttribute('data-yw-step-announcement') ?? '';
}
