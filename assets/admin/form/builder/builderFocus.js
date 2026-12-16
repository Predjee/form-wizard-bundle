/**
 * Elements that can take focus carry `data-hive-focus="<kind>:<key>"`; a marker on a wrapper focuses the first control
 * inside it.
 */

const CONTROLS = 'button, input, select, textarea';

/** Its uuid, or its position when it has none. Matches `fieldRows`. */
export function itemKey(item, index) {
  return typeof item?.id === 'string' && item.id !== '' ? item.id : `index-${index}`;
}

export function focusId(kind, key = null) {
  return key === null ? kind : `${kind}:${key}`;
}

/**
 * The same direction while the item can still move that way, otherwise the other, because a disabled button cannot hold
 * focus.
 */
export function moveButtonAfter(direction, to, count) {
  if (direction === 'up') {
    return to <= 0 ? 'down' : 'up';
  }

  return to >= count - 1 ? 'up' : 'down';
}

/** The next item, else the previous one; `null` when the list is empty. */
export function positionAfterDelete(index, remaining) {
  return remaining > 0 ? Math.min(index, remaining - 1) : null;
}

/** `false` when it is not rendered (yet). */
export function focusMarked(root, id) {
  const marked = Array.from(root?.querySelectorAll('[data-hive-focus]') ?? []).find((element) => element.getAttribute('data-hive-focus') === id);
  const target = marked?.matches(CONTROLS) ? marked : marked?.querySelector(CONTROLS);
  if (!target) {
    return false;
  }
  target.focus();

  return true;
}
