// Pure state of the inbox: selection, paging and empty states. No Sulu or DOM imports, so node tests run it as is.

export const DEBOUNCE_MS = 150;

export const ALL_CHIP = 'all';

/**
 * The id one step up (delta -1) or down (+1) from the current one; stays at the first or last row instead of wrapping.
 * Without a current selection, down starts at the first row and up at the last.
 */
export function moveSelection(ids, currentId, delta) {
  if (ids.length === 0) {
    return null;
  }

  const index = ids.indexOf(currentId);
  if (index === -1) {
    return delta < 0 ? ids[ids.length - 1] : ids[0];
  }

  return ids[Math.min(ids.length - 1, Math.max(0, index + delta))];
}

/** Rows of a next page appended; a row already shown (new submissions shift the pages) is not repeated. */
export function appendPage(rows, nextRows) {
  const seen = new Set(rows.map((row) => row.id));

  return [...rows, ...nextRows.filter((row) => !seen.has(row.id))];
}

export function hasMore(rows, total) {
  return rows.length < total;
}

/** The selection taken from the URL attribute; anything but a non-empty string means nobody is selected. */
export function selectionFromAttribute(value) {
  return typeof value === 'string' && value !== '' ? value : null;
}

/** Query string of the list request; `filters` are `[name, value]` pairs of the editor's filters. */
export function listQuery({ page, limit, chip, search, filters = [] }) {
  const query = new URLSearchParams({ page: String(page), limit: String(limit) });
  if (chip && chip !== ALL_CHIP) {
    query.set('chip', chip);
  }
  if (search) {
    query.set('search', search);
  }
  for (const [name, value] of filters) {
    query.append(name, value);
  }

  return query.toString();
}

/**
 * `'nobody'` when the form has no submissions at all, `'filtered'` when only the view, the search or the filters hide
 * them, `null` when there are rows to show.
 */
export function emptyStateOf({ rows, counts, chip, search, filtering = false }) {
  if (rows.length > 0) {
    return null;
  }

  const all = counts.find((count) => count.key === ALL_CHIP);
  if (!search && !filtering && (chip === ALL_CHIP || !chip) && (all === undefined || all.count === 0)) {
    return 'nobody';
  }

  return 'filtered';
}

const UNITS = [
  ['year', 365 * 24 * 3600],
  ['month', 30 * 24 * 3600],
  ['week', 7 * 24 * 3600],
  ['day', 24 * 3600],
  ['hour', 3600],
  ['minute', 60],
];

/** "3 hours ago" in the editor's language; under a minute reads "now". */
export function relativeTime(iso, now, locale) {
  const seconds = Math.round((new Date(iso).getTime() - now) / 1000);
  if (Number.isNaN(seconds)) {
    return '';
  }

  const format = new Intl.RelativeTimeFormat(locale, { numeric: 'auto' });
  for (const [unit, size] of UNITS) {
    if (Math.abs(seconds) >= size) {
      return format.format(Math.trunc(seconds / size), unit);
    }
  }

  return format.format(0, 'second');
}

/**
 * Runs `fn` once calls have paused for `ms`; `cancel()` drops a pending call, e.g. when the view unmounts.
 * The timer functions are injectable so tests do not wait.
 */
export function debounce(fn, ms = DEBOUNCE_MS, timers = {}) {
  // Taken out of the object: browsers throw "Illegal invocation" when setTimeout runs with another `this`.
  const { setTimeout: schedule = globalThis.setTimeout, clearTimeout: unschedule = globalThis.clearTimeout } = timers;
  let handle = null;
  const debounced = (...args) => {
    if (handle !== null) {
      unschedule(handle);
    }
    handle = schedule(() => {
      handle = null;
      fn(...args);
    }, ms);
  };
  debounced.cancel = () => {
    if (handle !== null) {
      unschedule(handle);
      handle = null;
    }
  };

  return debounced;
}

/** The list with one person's row replaced where it stands, so the selection and loaded pages stay. */
export function replaceRow(rows, row) {
  if (!row || typeof row.id !== 'string') {
    return rows;
  }

  return rows.map((current) => (current.id === row.id ? { ...current, ...row } : current));
}

/** What a row is called, as the server worked it out; the reference while a row has no title yet. */
export function rowTitle(row) {
  for (const value of [row?.title, row?.reference]) {
    if (typeof value === 'string' && value.trim() !== '') {
      return value.trim();
    }
  }

  return '';
}

/** The short answers under a row's title, or `null` when there is nothing to tell it apart further. */
export function rowSummary(row) {
  return typeof row?.summary === 'string' && row.summary.trim() !== '' ? row.summary.trim() : null;
}

const EXTRA_PAYMENT_KINDS = ['paid_twice', 'paid_after_cancelling'];

/**
 * The one badge that sets a row apart, the most urgent first: money the order does not keep (paid twice, or paid
 * after cancelling); a cancellation; *Over the limit* when it was paid after
 * its places were taken; a payment that has not completed; *Not handled yet* on a form that follows up submissions;
 * then the completed payment, or the submission state unless it is the usual *completed*. `null` when nothing stands
 * out.
 */
export function rowBadge(row, followUp = false) {
  const status = typeof row?.status === 'string' && row.status !== '' ? row.status : null;
  const payment = typeof row?.paymentStatus === 'string' && row.paymentStatus !== '' ? row.paymentStatus : null;

  if (EXTRA_PAYMENT_KINDS.includes(row?.extraPayment)) {
    return { kind: 'extra_payment', reason: row.extraPayment };
  }
  if (row?.submissionStatus === 'cancelled' && status !== null) {
    return { kind: 'status', label: status };
  }
  if (row?.submissionStatus !== 'cancelled' && Number.isSafeInteger(row?.overLimit) && row.overLimit > 0) {
    return { kind: 'over_limit' };
  }
  if (payment !== null && payment !== 'completed') {
    return { kind: 'payment', status: payment };
  }
  if (followUp === true && row?.handled !== true) {
    return { kind: 'not_handled' };
  }
  if (payment !== null) {
    return { kind: 'payment', status: payment };
  }
  if (row?.submissionStatus !== 'completed' && status !== null) {
    return { kind: 'status', label: status };
  }

  return null;
}
