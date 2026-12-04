// State of a money confirmation: one submit at a time, no cancel while it runs, retry after a failure.

export const Phase = Object.freeze({ IDLE: 'idle', SUBMITTING: 'submitting', DONE: 'done', FAILED: 'failed' });

/**
 * Holds the phase synchronously, so a second confirm in the same tick (double click, Enter held down) is refused
 * before React has re-rendered the disabled button. `onChange` receives every new phase.
 */
export function createConfirmation(action, onChange = () => {}) {
  let phase = Phase.IDLE;
  const set = (next) => {
    phase = next;
    onChange(next);
  };

  return {
    phase: () => phase,
    canConfirm: () => phase === Phase.IDLE || phase === Phase.FAILED,
    canCancel: () => phase !== Phase.SUBMITTING,
    confirm() {
      if (phase !== Phase.IDLE && phase !== Phase.FAILED) {
        return Promise.resolve(false);
      }
      set(Phase.SUBMITTING);

      return Promise.resolve()
        .then(action)
        .then(
          () => {
            set(Phase.DONE);
            return true;
          },
          () => {
            set(Phase.FAILED);
            return false;
          },
        );
    },
  };
}

/** The confirm label names the action and, when there is one, the amount: "Refund € 45,00". */
export const confirmLabel = (action, amount) => (amount ? `${action} ${amount}` : action);

/** Where Tab moves inside the dialog: wraps at both ends; -1 when nothing can take focus. */
export function nextFocusIndex(current, count, backwards) {
  if (count <= 0) {
    return -1;
  }
  if (current < 0 || current >= count) {
    return backwards ? count - 1 : 0;
  }

  return (current + (backwards ? count - 1 : 1)) % count;
}
