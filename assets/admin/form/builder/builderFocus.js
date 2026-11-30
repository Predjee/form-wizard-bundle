/**
 * Where keyboard focus goes after a builder action (FW-913). Elements that can take focus carry
 * `data-fw-focus="<kind>:<key>"`; a marker on a wrapper focuses the first control inside it.
 */

const CONTROLS = 'button, input, select, textarea';

/**
 * Stable key of a step, field or row field: its uuid, or its position when it has none. Matches `fieldRows`.
 */
export function itemKey(item, index) {
  return typeof item?.id === 'string' && item.id !== '' ? item.id : `index-${index}`;
}

export function focusId(kind, key = null) {
  return key === null ? kind : `${kind}:${key}`;
}

/**
 * The move button that keeps focus after an item moved to `to`: the same direction while the item can still move
 * that way, otherwise the other one, because a disabled button cannot hold focus.
 */
export function moveButtonAfter(direction, to, count) {
  if (direction === 'up') {
    return to <= 0 ? 'down' : 'up';
  }

  return to >= count - 1 ? 'up' : 'down';
}

/**
 * The position that takes focus after deleting `index` with `remaining` items left: the next item, else the
 * previous one; `null` when the list is empty.
 */
export function positionAfterDelete(index, remaining) {
  return remaining > 0 ? Math.min(index, remaining - 1) : null;
}

/**
 * Focuses the element marked `id` inside `root`. Returns `false` when it is not rendered (yet).
 */
export function focusMarked(root, id) {
  const marked = Array.from(root?.querySelectorAll('[data-fw-focus]') ?? []).find((element) => element.getAttribute('data-fw-focus') === id);
  const target = marked?.matches(CONTROLS) ? marked : marked?.querySelector(CONTROLS);
  if (!target) {
    return false;
  }
  target.focus();

  return true;
}
