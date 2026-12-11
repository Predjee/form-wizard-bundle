import assert from 'node:assert/strict';
import { test } from 'node:test';
import {
  attentionSections,
  changedSections,
  choicesOf,
  currentSection,
  emptySections,
  errorSections,
  fieldNotes,
  indexEntries,
  isReadOnly,
  isSwitch,
  isVisible,
  liveSummaries,
  requestedSectionId,
  saveState,
  sectionId,
  serverErrorTarget,
  shownErrors,
  suluEntryOf,
  switchValue,
  toSchemaOptions,
  valueNames,
} from '../../assets/admin/shared/settings/documentModel.js';

const sections = [
  {
    key: 'form.general',
    name: 'general',
    title: 'Publication',
    technical: false,
    fields: [
      { name: 'status', type: 'single_select' },
      { name: 'closesAt', type: 'date' },
    ],
  },
  {
    key: 'commerce.invoices',
    name: 'invoices',
    title: 'Invoices',
    technical: false,
    fields: [
      { name: 'invoiceMode', type: 'single_select' },
      { name: 'invoicesBlockedLink', type: 'hive_view_link' },
    ],
  },
  { key: 'webhook.webhooks', name: 'webhooks', title: 'Connections', technical: true, fields: [{ name: 'webhooks', type: 'hive_webhooks' }] },
  { key: null, name: null, title: null, fields: [{ name: 'code', type: 'text_line' }] },
];

test('section ids are anchors, an untitled section gets one by position', () => {
  assert.equal(sectionId(sections[0], 0), 'section-form-general');
  assert.equal(sectionId(sections[3], 3), 'section-part-3');
});

test('display fields hold no value', () => {
  assert.deepEqual(valueNames(sections[1]), ['invoiceMode']);
});

test('a section is changed when one of its values differs, arrays compared by content', () => {
  const saved = { status: 'online', closesAt: null, invoiceMode: 'off', webhooks: [{ url: 'a' }] };

  assert.deepEqual([...changedSections(sections, saved, { ...saved })], []);
  assert.deepEqual([...changedSections(sections, saved, { ...saved, webhooks: [{ url: 'a' }] })], []);
  assert.deepEqual(
    [...changedSections(sections, saved, { ...saved, closesAt: '2027-06-01', webhooks: [{ url: 'b' }] })],
    ['section-form-general', 'section-webhook-webhooks'],
  );
});

test('client errors mark their sections', () => {
  assert.deepEqual([...errorSections(sections, { invoiceMode: { keyword: 'required' }, other: null })], ['section-commerce-invoices']);
  assert.deepEqual([...errorSections(sections, null)], []);
});

test('a rejected save points to its field, also with a path behind the property', () => {
  assert.deepEqual(serverErrorTarget(sections, { property: 'webhooks.0.url' }), { sectionId: 'section-webhook-webhooks', field: 'webhooks' });
  assert.deepEqual(serverErrorTarget(sections, { property: 'closesAt' }), { sectionId: 'section-form-general', field: 'closesAt' });
  assert.equal(serverErrorTarget(sections, { property: 'unknown' }), null);
  assert.equal(serverErrorTarget(sections, { detail: 'no property' }), null);
});

test('the index lists titled sections with their summary and the strongest mark', () => {
  const entries = indexEntries(sections, {
    changed: new Set(['section-form-general', 'section-commerce-invoices']),
    errors: new Set(['section-form-general']),
    attention: new Set(['section-commerce-invoices', 'section-webhook-webhooks']),
    summaries: {
      'form.general': { key: 'summary.online', parameters: { date: '1 June' } },
      invoices: { key: 'summary.invoices', parameters: [] },
    },
  });

  assert.deepEqual(entries, [
    { id: 'section-form-general', title: 'Publication', summary: { key: 'summary.online', parameters: { date: '1 June' } }, mark: 'error', technical: false },
    { id: 'section-commerce-invoices', title: 'Invoices', summary: { key: 'summary.invoices', parameters: {} }, mark: 'changed', technical: false },
    { id: 'section-webhook-webhooks', title: 'Connections', summary: null, mark: 'attention', technical: true },
  ]);
});

test('the current section follows the scroll position and takes the last one at the bottom', () => {
  const tops = [{ id: 'a', top: -400 }, { id: 'b', top: 60 }, { id: 'c', top: 700 }];

  assert.equal(currentSection(tops, 120, false), 'b');
  assert.equal(currentSection(tops, 0, false), 'a');
  assert.equal(currentSection(tops, 120, true), 'c');
  assert.equal(currentSection([], 120, false), null);
});

test('a section is read-only when the resource lists its key', () => {
  assert.equal(isReadOnly(sections[0], { _readOnly: ['form.general'] }), true);
  assert.equal(isReadOnly(sections[1], { _readOnly: ['form.general'] }), false);
  assert.equal(isReadOnly(sections[3], { _readOnly: [null] }), false);
});

test('visibility uses the evaluator and shows the field when the condition cannot be read', () => {
  const evaluate = (expression, data) => {
    if (expression === 'broken') {
      throw new Error('parse error');
    }

    return data.paymentMode !== 'offline';
  };

  assert.equal(isVisible({ name: 'a' }, {}, evaluate), true);
  assert.equal(isVisible({ visibleCondition: 'paymentMode != "offline"' }, { paymentMode: 'offline' }, evaluate), false);
  assert.equal(isVisible({ visibleCondition: 'paymentMode != "offline"' }, { paymentMode: 'online' }, evaluate), true);
  assert.equal(isVisible({ visibleCondition: 'broken' }, {}, evaluate), true);
});

test('options become the schema options Sulu field components read', () => {
  assert.deepEqual(toSchemaOptions({
    min: 0,
    values: [{ name: 'nl', value: null, title: 'Dutch' }],
    schemes: [{ name: 'https', value: 'https', title: null }],
  }), {
    min: { name: 'min', value: 0 },
    values: { name: 'values', value: [{ name: 'nl', value: 'nl', title: 'Dutch' }] },
    schemes: { name: 'schemes', value: [{ name: 'https', value: 'https', title: undefined }] },
  });
});

test('every checkbox is drawn as a switch', () => {
  assert.equal(isSwitch({ type: 'checkbox', options: { type: 'toggler' } }), true);
  assert.equal(isSwitch({ type: 'checkbox', options: {} }), true);
  assert.equal(isSwitch({ type: 'text_line', options: {} }), false);
});

test('the save state counts changed sections', () => {
  assert.deepEqual(saveState(0), { key: 'yiggle_hive.settings.all_saved', parameters: {} });
  assert.deepEqual(saveState(2), { key: 'yiggle_hive.settings.changed', parameters: { count: 2 } });
});

test('a field is found in the Sulu schema inside its section', () => {
  const schema = {
    general: { type: 'section', items: { status: { type: 'single_select' } } },
    title: { type: 'text_line' },
  };

  assert.deepEqual(suluEntryOf(schema, 'status'), { type: 'single_select' });
  assert.deepEqual(suluEntryOf(schema, 'title'), { type: 'text_line' });
  assert.equal(suluEntryOf(schema, 'general'), null);
  assert.equal(suluEntryOf(null, 'title'), null);
});

test('a client formula replaces the server summary while it gives a sentence', () => {
  const server = { 'form.general': { key: 'server.general', parameters: { a: 1 } }, 'webhook.webhooks': { key: 'server.hooks', parameters: {} } };
  const extensions = {
    'form.general': { summary: (data, own) => ({ key: 'client.general', parameters: { status: data.status, was: own.key } }) },
    'commerce.invoices': { summary: () => null },
  };
  const summaries = liveSummaries(sections, { status: 'online' }, server, (key) => extensions[key] ?? null);

  assert.deepEqual(summaries['form.general'], { key: 'client.general', parameters: { status: 'online', was: 'server.general' } });
  assert.equal(summaries['webhook.webhooks'].key, 'server.hooks');
  assert.equal('commerce.invoices' in summaries, false);
});

test('a formula that throws keeps the server summary', () => {
  const server = { 'form.general': { key: 'server.general', parameters: {} } };
  const summaries = liveSummaries(sections, {}, server, () => ({ summary: () => { throw new Error('broken'); } }));

  assert.equal(summaries['form.general'].key, 'server.general');
  assert.deepEqual(liveSummaries(sections, {}, null, () => null), {});
});

test('notes are collected per field, with an unknown tone read as info', () => {
  const now = new Date('2026-12-07T12:00:00');
  const extensions = {
    'form.general': { notes: (data, at) => ({ closesAt: { tone: 'attention', key: 'past', parameters: { at: at.getFullYear() } }, status: { tone: 'loud', key: 'draft' } }) },
    'commerce.invoices': { notes: () => { throw new Error('broken'); } },
  };
  const notes = fieldNotes(sections, {}, (key) => extensions[key] ?? null, now);

  assert.deepEqual(notes, {
    closesAt: { tone: 'attention', key: 'past', parameters: { at: 2026 } },
    status: { tone: 'info', key: 'draft', parameters: {} },
  });
});

test('a requested section is found by key when it has a title', () => {
  assert.equal(requestedSectionId(sections, 'webhook.webhooks'), 'section-webhook-webhooks');
  assert.equal(requestedSectionId(sections, 'form.unknown'), null);
  assert.equal(requestedSectionId([{ key: 'loose', title: null, fields: [] }], 'loose'), null);
});

test('an extension marks a section as needing attention from the summary shown', () => {
  const summaries = { 'form.general': { key: 'general', parameters: { state: 'missing' } } };
  const extensions = {
    'form.general': { attention: (data, summary) => summary?.parameters.state === 'missing' },
    'commerce.invoices': { attention: () => { throw new Error('broken'); } },
  };
  const marked = attentionSections(sections, {}, summaries, (key) => extensions[key] ?? null);

  assert.deepEqual([...marked], ['section-form-general']);
});

test('a section whose fields are all hidden is empty', () => {
  const paying = [{ key: 'commerce.customers', title: 'Customers', fields: [{ name: 'buyers', visibleCondition: 'paying' }] }, ...sections];
  const evaluate = (expression, data) => data[expression] === true;

  assert.deepEqual([...emptySections(paying, { paying: false }, evaluate)], ['section-commerce-customers']);
  assert.deepEqual([...emptySections(paying, { paying: true }, evaluate)], []);
});

test('a two-way select can be drawn as a switch that stores its own values', () => {
  const field = { type: 'single_select', options: { display: 'switch', on_value: 'charged', off_value: 'not_charged' } };
  const toggle = switchValue(field, 'charged');

  assert.equal(isSwitch(field), true);
  assert.equal(toggle.checked, true);
  assert.equal(toggle.valueOf(false), 'not_charged');
  assert.equal(switchValue({ type: 'checkbox' }, 1).valueOf(true), true);
});

// Sulu keeps its form schema in MobX 4, where an observable array is an array-like object, not an Array.
const observableArrayLike = (items) => Object.assign(Object.create({ slice() { return items.slice(); } }), { ...items, length: items.length });

test('choice cards come from the settings schema, and from Sulu\'s observable schema when the settings schema has none', () => {
  const values = [{ name: 'none', value: null, title: 'No, the form is free' }, { name: 'required', value: null, title: 'Yes, visitors pay' }];
  const field = { name: 'paymentMode', options: { display: 'cards', values } };
  const suluEntry = { options: { values: { name: 'values', value: observableArrayLike([{ name: 'none', title: 'Sulu title' }]) } } };
  const expected = [{ value: 'none', label: 'No, the form is free' }, { value: 'required', label: 'Yes, visitors pay' }];

  assert.deepEqual(choicesOf(field, suluEntry), expected);
  assert.deepEqual(choicesOf(field, { options: { values: { value: [] } } }), expected);
  assert.deepEqual(choicesOf({ name: 'type', options: { display: 'cards' } }, { options: { values: { value: observableArrayLike(values) } } }), expected);
  assert.deepEqual(choicesOf({ name: 'type', options: { display: 'cards' } }, null), []);
  assert.deepEqual(choicesOf({ options: { values: [{ name: 'fixed' }, null, { title: 'no name' }] } }, null), [{ value: 'fixed', label: 'fixed' }]);
});

test('a choice card takes its explanation and icon from the cards option, in either schema', () => {
  const values = [{ name: 'offline', title: 'Themselves' }, { name: 12, title: 'Online' }];
  const cards = [{ name: 'offline', value: 'banknote', title: 'You collect the money yourself.' }, { name: '12', value: null, title: null }];
  const expected = [{ value: 'offline', label: 'Themselves', help: 'You collect the money yourself.', icon: 'banknote' }, { value: 12, label: 'Online' }];

  assert.deepEqual(choicesOf({ options: { display: 'cards', values, cards } }, null), expected);
  assert.deepEqual(choicesOf({ options: { display: 'cards' } }, { options: { values: { value: observableArrayLike(values) }, cards: { value: observableArrayLike(cards) } } }), expected);
});

test('errors show for fields the editor left, and all of them after a save attempt', () => {
  const errors = { code: { keyword: 'required' }, value: { keyword: 'required' }, note: null };

  assert.deepEqual(shownErrors(errors), {});
  assert.deepEqual(Object.keys(shownErrors(errors, { finished: ['code', 'note'] })), ['code']);
  assert.deepEqual(Object.keys(shownErrors(errors, { showAll: true })), ['code', 'value']);
  assert.deepEqual(shownErrors(null, { showAll: true }), {});
});
