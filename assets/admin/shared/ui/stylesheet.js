/** Adds a stylesheet once per page under the given id, before the first component that needs it paints. */
export function ensureStylesheet(id, css) {
  if (typeof document === 'undefined' || document.getElementById(id)) {
    return;
  }

  const style = document.createElement('style');
  style.id = id;
  style.textContent = css;
  document.head.appendChild(style);
}
