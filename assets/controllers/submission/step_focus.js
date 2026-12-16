/**
 * The first invalid field, else the sold-out notice, else the step heading.
 *
 * @param {ParentNode} root the rendered frame
 * @returns {HTMLElement|null}
 */
export function stepFocusTarget(root) {
  const summary = Array.from(root.querySelectorAll('[data-hive-error-summary]')).find(isShown);

  return summary ?? root.querySelector('[data-hive-step-heading]');
}

/**
 * "Step x of y: title" for a step heading, nothing for the error summary, which screen readers read on focus.
 *
 * @param {Element|null} target
 * @returns {string}
 */
export function stepAnnouncement(target) {
  return target?.getAttribute('data-hive-step-announcement') ?? '';
}

// The order summary renders twice (sidebar and mobile), and only one of them shows at a time.
function isShown(element) {
  return typeof element.checkVisibility !== 'function' || element.checkVisibility();
}
