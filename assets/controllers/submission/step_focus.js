/**
 * Where focus goes after the form frame rendered a step: the first shown error summary of a failed validation or
 * a sold-out item, otherwise the heading of the step.
 *
 * @param {ParentNode} root the rendered frame
 * @returns {HTMLElement|null}
 */
export function stepFocusTarget(root) {
  const summary = Array.from(root.querySelectorAll('[data-hive-error-summary]')).find(isShown);

  return summary ?? root.querySelector('[data-hive-step-heading]');
}

/**
 * What the live region says for a focus target: "Step x of y: title" for a step heading, nothing for the error
 * summary, which screen readers read on focus.
 *
 * @param {Element|null} target
 * @returns {string}
 */
export function stepAnnouncement(target) {
  return target?.getAttribute('data-hive-step-announcement') ?? '';
}

// The order summary renders twice (sidebar and mobile), and only one of them is shown at a time.
function isShown(element) {
  return typeof element.checkVisibility !== 'function' || element.checkVisibility();
}
