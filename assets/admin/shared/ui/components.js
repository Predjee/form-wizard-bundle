// The decisions behind the base components, kept free of React so they can be tested on their own.

export const BUTTON_VARIANTS = ['primary', 'accent', 'secondary', 'ghost'];

export function buttonClassName({ variant = 'secondary', small = false, iconOnly = false, loading = false } = {}) {
  if (!BUTTON_VARIANTS.includes(variant)) {
    throw new Error(`Unknown button variant "${variant}".`);
  }

  return ['yh-btn', `yh-btn--${variant}`, small && 'yh-btn--small', iconOnly && 'yh-btn--icon', loading && 'yh-btn--loading'].filter(Boolean).join(' ');
}

const COUNT_CAP = 999;

/** The number in a count bubble, or null when there is nothing to count. */
export function countText(count) {
  if (!Number.isInteger(count) || count < 0) {
    return null;
  }

  return count > COUNT_CAP ? `${COUNT_CAP}+` : String(count);
}

/** Initials of the first and last word, so "Jan de Vries" reads "JV" and an e-mail address its first letter. */
export function initialsOf(name) {
  const words = String(name ?? '').trim().split(/\s+/).filter(Boolean);
  if (words.length === 0) {
    return '?';
  }

  const first = Array.from(words[0])[0];
  const last = words.length > 1 ? Array.from(words[words.length - 1])[0] : '';

  return `${first}${last}`.toLocaleUpperCase();
}

/** The same person always gets the same colour, on every screen and after every reload. */
export function colorIndexOf(key, count) {
  let hash = 0;
  for (const character of String(key ?? '').trim().toLowerCase()) {
    hash = (hash * 31 + character.codePointAt(0)) >>> 0;
  }

  return hash % count;
}

/** Index of the filter that takes focus after one is removed: the next one, or the new last one. */
export function focusAfterRemoval(removedIndex, remaining) {
  if (remaining === 0) {
    return null;
  }

  return Math.min(removedIndex, remaining - 1);
}

/** Whether a pointer press landed outside every given element, so a popover closes. */
export function isOutside(target, elements) {
  return !elements.some((element) => element && element.contains(target));
}

const MENU_KEYS = ['ArrowDown', 'ArrowUp', 'Home', 'End'];

/** The menu item an arrow, Home or End key moves to, wrapping at the ends; null for any other key. */
export function menuFocusIndex(key, current, count) {
  if (!MENU_KEYS.includes(key) || count === 0) {
    return null;
  }
  if (key === 'Home') {
    return 0;
  }
  if (key === 'End') {
    return count - 1;
  }
  if (current < 0) {
    return key === 'ArrowDown' ? 0 : count - 1;
  }

  return (current + (key === 'ArrowDown' ? 1 : -1) + count) % count;
}
