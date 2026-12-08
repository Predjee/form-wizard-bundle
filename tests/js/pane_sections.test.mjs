import assert from 'node:assert/strict';
import { test } from 'node:test';
import { answerRows, renderableSections, sectionTypes } from '../../assets/admin/submission/sections/sectionRules.js';

test('the pane knows the five section types of the detail response', () => {
  assert.deepEqual(sectionTypes().sort(), ['answers', 'documents', 'history', 'money', 'notice']);
});

test('unknown section types are skipped, not rendered as raw data', () => {
  const sections = [
    { type: 'notice', tone: 'pending', text: 'Started paying, not finished.' },
    { type: 'spreadsheet', rows: [['<b>raw</b>']] },
    { type: 'history', events: [] },
  ];

  assert.deepEqual(renderableSections(sections).map(({ section }) => section.type), ['notice', 'history']);
});

test('a known type with content of the wrong shape is skipped as well', () => {
  const sections = [
    { type: 'notice', tone: 'loud', text: 'Unknown tone' },
    { type: 'notice', tone: 'info', text: { html: '<i>x</i>' } },
    { type: 'money', lines: 'all of them', total: '€10.00' },
    { type: 'answers', steps: [] },
    null,
    'history',
  ];

  assert.deepEqual(renderableSections(sections).map(({ section }) => section.type), ['answers']);
});

test('keys stay stable and unique per position', () => {
  const keys = renderableSections([
    { type: 'notice', tone: 'info', text: 'a' },
    { type: 'notice', tone: 'problem', text: 'b' },
  ]).map(({ key }) => key);

  assert.deepEqual(keys, ['notice-0', 'notice-1']);
});

test('a response without sections renders nothing', () => {
  assert.deepEqual(renderableSections(undefined), []);
});

test('documents need a text label for every item', () => {
  const sections = [
    { type: 'documents', items: [{ label: 'Invoice 2027-00001', href: '/admin/api/hive/invoices/1' }] },
    { type: 'documents', items: [{ label: { html: '<b>x</b>' } }] },
  ];

  assert.equal(renderableSections(sections).length, 1);
});

test('a repeatable group answer is shown per entry only when every field is a label and a value', () => {
  const rows = [[{ label: 'First name', value: 'Jan' }], [{ label: 'First name', value: 'Piet' }, { label: 'Distance', value: '5 km' }]];

  assert.deepEqual(answerRows({ label: 'Participants', value: '2', rows }), rows);
  assert.deepEqual(answerRows({ label: 'Participants', value: '–', rows: [] }), []);
  assert.equal(answerRows({ label: 'E-mail', value: 'a@b.test' }), null);
  assert.equal(answerRows({ label: 'Participants', value: '1', rows: [[{ label: 'Note', value: { html: '<b>x</b>' } }]] }), null);
  assert.equal(answerRows({ label: 'Participants', value: '1', rows: 'Jan' }), null);
});
