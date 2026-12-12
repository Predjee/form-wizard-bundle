// Pure state of the inbox filter panel: what is chosen, how it reads as tokens and how it goes into the list request.

export const WHEN = ['any', 'today', 'week', 'period'];

export const HANDLED = ['either', 'yes', 'no'];

export const NO_FILTERS = Object.freeze({ when: 'any', from: '', to: '', handled: 'either', answers: Object.freeze({}) });

const WHEN_TOKEN = 'when';
const HANDLED_TOKEN = 'handled';
const ANSWER_TOKEN = 'answer:';

/** Chooses a period; any choice but a custom period forgets the dates typed for it. */
export function withWhen(filters, when) {
  if (!WHEN.includes(when)) {
    return filters;
  }

  return when === 'period' ? { ...filters, when } : { ...filters, when, from: '', to: '' };
}

export function withPeriod(filters, from, to) {
  return { ...filters, when: 'period', from: from ?? '', to: to ?? '' };
}

export function withHandled(filters, handled) {
  return HANDLED.includes(handled) ? { ...filters, handled } : filters;
}

/** Ticks or unticks one option of a question; a question without ticked options filters nothing. */
export function toggleAnswer(filters, key, value) {
  const current = filters.answers[key] ?? [];
  const next = current.includes(value) ? current.filter((item) => item !== value) : [...current, value];
  const answers = { ...filters.answers };
  if (next.length === 0) {
    delete answers[key];
  } else {
    answers[key] = next;
  }

  return { ...filters, answers };
}

/** A local calendar day as the server reads it, `YYYY-MM-DD`. */
export function isoDay(date) {
  const pad = (number) => String(number).padStart(2, '0');

  return `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}`;
}

/** The days the *when* choice covers, both ends included; a week starts on Monday. `null` for any time. */
export function periodOf(filters, now = new Date()) {
  if (filters.when === 'today') {
    return { from: isoDay(now), to: isoDay(now) };
  }
  if (filters.when === 'week') {
    const monday = new Date(now.getFullYear(), now.getMonth(), now.getDate() - ((now.getDay() + 6) % 7));

    return { from: isoDay(monday), to: isoDay(now) };
  }
  if (filters.when === 'period' && (filters.from !== '' || filters.to !== '')) {
    return { from: filters.from, to: filters.to };
  }

  return null;
}

/** Whether the editor's filters can hide anyone. */
export function isFiltering(filters) {
  return periodOf(filters) !== null || filters.handled !== 'either' || Object.keys(filters.answers).length > 0;
}

/** The query parameters of the filters, in the `filter[...]` form the list endpoint reads. */
export function filterParameters(filters, { followUp = false, now = new Date() } = {}) {
  const parameters = [];
  const period = periodOf(filters, now);
  if (period?.from) {
    parameters.push(['filter[createdAt][from]', period.from]);
  }
  if (period?.to) {
    parameters.push(['filter[createdAt][to]', period.to]);
  }
  // A form that does not follow up its submissions refuses the handled filter.
  if (followUp && filters.handled !== 'either') {
    parameters.push(['filter[handled]', filters.handled === 'yes' ? 'true' : 'false']);
  }
  for (const [key, values] of Object.entries(filters.answers)) {
    for (const value of values) {
      parameters.push([`filter[answers][${key}][]`, value]);
    }
  }

  return parameters;
}

/** Ticked options of questions the form no longer offers are dropped, so a stale choice cannot fail the request. */
export function withinQuestions(filters, questions) {
  const answers = {};
  for (const question of questions) {
    const offered = question.options.map((option) => option.value);
    const kept = (filters.answers[question.key] ?? []).filter((value) => offered.includes(value));
    if (kept.length > 0) {
      answers[question.key] = kept;
    }
  }

  return { ...filters, answers };
}

/**
 * The active filters as tokens, one per question with its ticked options by label. `t(key, parameters)` translates
 * the inbox's filter texts; dates read in the editor's locale.
 */
export function filterTokens(filters, { questions = [], followUp = false, t, locale } = {}) {
  const tokens = [];
  const period = periodOf(filters);
  if (period !== null) {
    tokens.push({ id: WHEN_TOKEN, label: whenLabel(filters, period, t, locale) });
  }
  if (followUp && filters.handled !== 'either') {
    tokens.push({ id: HANDLED_TOKEN, label: t(`filter.handled_${filters.handled}`) });
  }
  for (const question of questions) {
    const chosen = filters.answers[question.key] ?? [];
    if (chosen.length > 0) {
      const labels = question.options.filter((option) => chosen.includes(option.value)).map((option) => option.label);
      tokens.push({ id: `${ANSWER_TOKEN}${question.key}`, label: `${question.label}: ${labels.join(', ')}` });
    }
  }

  return tokens;
}

/** The filters without the one a token stands for. */
export function withoutToken(filters, id) {
  if (id === WHEN_TOKEN) {
    return withWhen(filters, 'any');
  }
  if (id === HANDLED_TOKEN) {
    return withHandled(filters, 'either');
  }
  if (id.startsWith(ANSWER_TOKEN)) {
    const answers = { ...filters.answers };
    delete answers[id.slice(ANSWER_TOKEN.length)];

    return { ...filters, answers };
  }

  return filters;
}

function whenLabel(filters, period, t, locale) {
  if (filters.when !== 'period') {
    return t(`filter.token_${filters.when}`);
  }

  const day = (iso) => new Intl.DateTimeFormat(locale, { day: 'numeric', month: 'short', year: 'numeric' })
    .format(new Date(`${iso}T00:00:00`));
  if (period.from && period.to) {
    return t('filter.period_between', { from: day(period.from), to: day(period.to) });
  }

  return period.from ? t('filter.period_from', { from: day(period.from) }) : t('filter.period_until', { to: day(period.to) });
}
