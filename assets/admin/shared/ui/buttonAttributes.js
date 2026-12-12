/**
 * A `buttonRef` for Sulu's Button, which passes no ARIA or data attributes through: sets them on the element itself.
 * An attribute given as null, undefined or false is removed, so a changing value stays in sync.
 */
export function buttonAttributes(attributes) {
  return (element) => {
    if (!element) {
      return;
    }
    for (const [name, value] of Object.entries(attributes)) {
      if (value === null || value === undefined || value === false) {
        element.removeAttribute(name);
      } else {
        element.setAttribute(name, String(value));
      }
    }
  };
}
