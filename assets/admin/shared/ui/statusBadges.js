// Tone and label of every money state the admin shows, so each screen names a state the same way.

const TONES = {
  payment: {
    open: 'neutral',
    pending: 'warning',
    completed: 'success',
    cancelled: 'neutral',
    failed: 'danger',
    expired: 'neutral',
    refunded: 'neutral',
    charged_back: 'danger',
  },
  order: {
    placed: 'neutral',
    paid: 'success',
    cancelled: 'neutral',
    partially_refunded: 'warning',
    refunded: 'neutral',
    charged_back: 'danger',
  },
  invoice: {
    issued: 'success',
    credited: 'neutral',
  },
  refund: {
    pending: 'warning',
    completed: 'success',
    failed: 'danger',
  },
};

export const UNKNOWN_LABEL = 'yiggle_hive.status.unknown';

/** Every kind with its states, for screens and tests that need the full list. */
export const statusKinds = () => Object.fromEntries(Object.entries(TONES).map(([kind, states]) => [kind, Object.keys(states)]));

/** `{ tone, labelKey }` of a state; a state the admin does not know yet reads "Unknown" instead of a machine name. */
export function badgeOf(kind, status) {
  const tone = Object.hasOwn(TONES, kind) && Object.hasOwn(TONES[kind], status) ? TONES[kind][status] : null;
  if (tone === null) {
    return { tone: 'neutral', labelKey: UNKNOWN_LABEL };
  }

  return { tone, labelKey: `yiggle_hive.status.${kind}.${status}` };
}
