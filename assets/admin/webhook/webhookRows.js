// Pure helpers of the webhooks field: the stored row shape ({ id, url, events, secret }) stays exactly as before.
export const EVENT_CREATED = 'submission.created';
export const EVENT_COMPLETED = 'submission.completed';

// The "when" dropdown of a card; "both" keeps webhooks that listen to both events readable.
export const WHEN_CHOICES = ['completed', 'created', 'both'];

const EVENTS_BY_CHOICE = {
  created: [EVENT_CREATED],
  completed: [EVENT_COMPLETED],
  both: [EVENT_CREATED, EVENT_COMPLETED],
};

export function whenOf(events) {
  const list = Array.isArray(events) ? events : [];
  const created = list.includes(EVENT_CREATED);
  const completed = list.includes(EVENT_COMPLETED);
  if (created && completed) {
    return 'both';
  }

  return created ? 'created' : completed ? 'completed' : null;
}

export function eventsOf(when) {
  return [...(EVENTS_BY_CHOICE[when] ?? [])];
}

export function newWebhook() {
  return { url: '', events: eventsOf('completed') };
}

export function rowsOf(value) {
  return Array.isArray(value) ? value.filter((row) => row && typeof row === 'object') : [];
}

const sameEvents = (a, b) => whenOf(a) === whenOf(b);

/**
 * A test message and a new secret act on the saved webhook, so they wait until the card is saved as shown.
 */
export function savedAsShown(row, savedById) {
  const saved = row?.id ? savedById.get(row.id) : undefined;

  return saved !== undefined && saved.url === row.url && sameEvents(saved.events, row.events);
}

export function savedIndex(rows) {
  return new Map(rowsOf(rows).filter((row) => typeof row.id === 'string' && row.id !== '').map((row) => [row.id, { url: row.url ?? '', events: row.events ?? [] }]));
}

export function maskSecret(secret) {
  return typeof secret === 'string' && secret.length > 4 ? `${'•'.repeat(12)}${secret.slice(-4)}` : '';
}

/**
 * What the editor reads about one delivery or test message: a translation key and its parameters.
 */
export function outcomeOf(result) {
  if (!result) {
    return { key: 'never', tone: 'neutral', params: {} };
  }
  if (result.succeeded) {
    return { key: 'delivered', tone: 'neutral', params: {} };
  }
  if (result.refused) {
    return { key: 'refused', tone: 'warning', params: {} };
  }
  if (typeof result.statusCode === 'number') {
    return { key: 'answered_error', tone: 'warning', params: { status: result.statusCode } };
  }

  return { key: 'unreachable', tone: 'warning', params: {} };
}
