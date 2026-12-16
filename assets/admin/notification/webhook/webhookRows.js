// A row keeps the shape stored with the form: { id, url, events, secret }.
export const EVENT_CREATED = 'submission.created';
export const EVENT_COMPLETED = 'submission.completed';
export const EVENT_CANCELLED = 'submission.cancelled';
export const EVENT_REFUNDED = 'submission.refunded';

const EXTRA_EVENTS = [EVENT_CANCELLED, EVENT_REFUNDED];

let refundsAvailable = false;

// Refunds only exist with payments.
export function setRefundsAvailable(enabled) {
  refundsAvailable = enabled === true;
}

export const areRefundsAvailable = () => refundsAvailable;

// "both" keeps webhooks that listen to both events readable.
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

export const hasEvent = (events, event) => Array.isArray(events) && events.includes(event);

export function withEvent(events, event, on) {
  const others = (Array.isArray(events) ? events : []).filter((existing) => existing !== event);

  return on ? [...others, event] : others;
}

export const eventsWithWhen = (events, when) => [...eventsOf(when), ...EXTRA_EVENTS.filter((event) => hasEvent(events, event))];

export function newWebhook() {
  return { url: '', events: eventsOf('completed') };
}

export function rowsOf(value) {
  return Array.isArray(value) ? value.filter((row) => row && typeof row === 'object') : [];
}

const sameEvents = (a, b) => whenOf(a) === whenOf(b) && EXTRA_EVENTS.every((event) => hasEvent(a, event) === hasEvent(b, event));

/** They act on the saved webhook, so they wait until the card is saved as shown. */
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
