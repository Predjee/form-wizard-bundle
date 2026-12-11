import assert from 'node:assert/strict';
import { test } from 'node:test';
import {
  NO_FILTERS,
  filterParameters,
  filterTokens,
  isFiltering,
  periodOf,
  toggleAnswer,
  withHandled,
  withPeriod,
  withWhen,
  withinQuestions,
  withoutToken,
} from '../../assets/admin/submission/inbox/inboxFilterState.js';

const QUESTIONS = [
  { key: 'step::ticket', label: 'Ticket', options: [{ value: 'adult', label: 'Adult' }, { value: 'child', label: 'Child' }] },
  { key: 'step::lunch', label: 'Lunch', options: [{ value: '1', label: 'Yes please' }, { value: '0', label: 'No' }] },
];

const t = (key, parameters) => (parameters ? `${key} ${JSON.stringify(parameters)}` : key);

// Thursday 10 December 2026, in the local time zone.
const THURSDAY = new Date(2026, 11, 10, 15, 30);

test('no filters hide nobody and send nothing', () => {
  assert.equal(isFiltering(NO_FILTERS), false);
  assert.deepEqual(filterParameters(NO_FILTERS, { followUp: true, now: THURSDAY }), []);
  assert.deepEqual(filterTokens(NO_FILTERS, { questions: QUESTIONS, followUp: true, t }), []);
});

test('options of one question are ticked and unticked', () => {
  let filters = toggleAnswer(NO_FILTERS, 'step::ticket', 'adult');
  filters = toggleAnswer(filters, 'step::ticket', 'child');
  assert.deepEqual(filters.answers, { 'step::ticket': ['adult', 'child'] });

  filters = toggleAnswer(toggleAnswer(filters, 'step::ticket', 'adult'), 'step::ticket', 'child');
  assert.deepEqual(filters.answers, {}, 'A question without ticked options is no filter.');
  assert.deepEqual(NO_FILTERS.answers, {}, 'The empty filters are never changed.');
});

test('today and this week are whole days; a week starts on Monday', () => {
  assert.deepEqual(periodOf(withWhen(NO_FILTERS, 'today'), THURSDAY), { from: '2026-12-10', to: '2026-12-10' });
  assert.deepEqual(periodOf(withWhen(NO_FILTERS, 'week'), THURSDAY), { from: '2026-12-07', to: '2026-12-10' });
  assert.deepEqual(periodOf(withWhen(NO_FILTERS, 'week'), new Date(2026, 11, 13)), { from: '2026-12-07', to: '2026-12-13' }, 'Sunday ends the week.');
  assert.equal(periodOf(withWhen(NO_FILTERS, 'period')), null, 'A period without dates filters nothing.');
});

test('choosing another when forgets the typed dates', () => {
  const period = withPeriod(NO_FILTERS, '2026-12-01', '2026-12-05');
  assert.deepEqual(withWhen(period, 'today'), { ...NO_FILTERS, when: 'today' });
  assert.deepEqual(withWhen(period, 'period'), period);
  assert.equal(withWhen(NO_FILTERS, 'yesterday'), NO_FILTERS);
});

test('the filters go into the request as the list endpoint reads them', () => {
  let filters = withPeriod(NO_FILTERS, '2026-12-01', '');
  filters = withHandled(filters, 'no');
  filters = toggleAnswer(toggleAnswer(filters, 'step::ticket', 'adult'), 'step::ticket', 'child');

  assert.deepEqual(filterParameters(filters, { followUp: true }), [
    ['filter[createdAt][from]', '2026-12-01'],
    ['filter[handled]', 'false'],
    ['filter[answers][step::ticket][]', 'adult'],
    ['filter[answers][step::ticket][]', 'child'],
  ]);
  assert.deepEqual(
    filterParameters(filters, { followUp: false }).map(([name]) => name),
    ['filter[createdAt][from]', 'filter[answers][step::ticket][]', 'filter[answers][step::ticket][]'],
    'A form that does not follow up gets no handled filter.',
  );
});

test('tokens name the filters by label, one per question', () => {
  let filters = withWhen(NO_FILTERS, 'week');
  filters = withHandled(filters, 'yes');
  filters = toggleAnswer(toggleAnswer(filters, 'step::ticket', 'child'), 'step::lunch', '1');

  assert.deepEqual(filterTokens(filters, { questions: QUESTIONS, followUp: true, t }), [
    { id: 'when', label: 'filter.token_week' },
    { id: 'handled', label: 'filter.handled_yes' },
    { id: 'answer:step::ticket', label: 'Ticket: Child' },
    { id: 'answer:step::lunch', label: 'Lunch: Yes please' },
  ]);
});

test('a period token reads its dates in the editor language', () => {
  const [token] = filterTokens(withPeriod(NO_FILTERS, '2026-12-01', '2026-12-05'), { t, locale: 'en-GB' });

  assert.equal(token.label, 'filter.period_between {"from":"1 Dec 2026","to":"5 Dec 2026"}');
  assert.equal(filterTokens(withPeriod(NO_FILTERS, '', '2026-12-05'), { t, locale: 'en-GB' })[0].label, 'filter.period_until {"to":"5 Dec 2026"}');
});

test('removing a token removes only its filter', () => {
  let filters = withWhen(NO_FILTERS, 'today');
  filters = withHandled(filters, 'no');
  filters = toggleAnswer(toggleAnswer(filters, 'step::ticket', 'adult'), 'step::lunch', '0');

  assert.equal(withoutToken(filters, 'when').when, 'any');
  assert.equal(withoutToken(filters, 'handled').handled, 'either');
  assert.deepEqual(withoutToken(filters, 'answer:step::ticket').answers, { 'step::lunch': ['0'] });
  assert.equal(withoutToken(filters, 'unknown'), filters);
});

test('a choice the form no longer offers is dropped', () => {
  let filters = toggleAnswer(NO_FILTERS, 'step::ticket', 'vip');
  filters = toggleAnswer(filters, 'step::ticket', 'adult');
  filters = toggleAnswer(filters, 'step::gone', 'x');

  assert.deepEqual(withinQuestions(filters, QUESTIONS).answers, { 'step::ticket': ['adult'] });
});
