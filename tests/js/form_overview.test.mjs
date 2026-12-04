import assert from 'node:assert/strict';
import { test } from 'node:test';
import {
  SUBMISSIONS_VIEW,
  TAB_VIEWS,
  isEmptyForm,
  latestSubmissionsOf,
  registrationsOf,
  summaryGroups,
  viewOf,
  warningsOf,
} from '../../assets/admin/form/overview/overviewModel.js';
import { requestOpen, takeOpenRequest } from '../../assets/admin/shared/sectionToggleState.js';

const summary = (key) => ({ key, parameters: {} });

test('tab keys lead to the form tab views, unknown tabs to none', () => {
  assert.equal(viewOf('steps'), 'yiggle_form_wizard.form_edit.steps');
  assert.equal(viewOf('settings'), 'yiggle_form_wizard.form_edit.details');
  assert.equal(viewOf('emails'), 'yiggle_form_wizard.form_edit.email');
  assert.equal(viewOf('payment'), 'yiggle_form_wizard.form_edit.payment');
  assert.equal(viewOf('app_costs'), null);
  assert.equal(viewOf('toString'), null);
  assert.equal(SUBMISSIONS_VIEW, 'yiggle_form_wizard.form_edit.submissions');
});

test('summaries are grouped in tab order, host tabs last, empty groups left out', () => {
  const groups = summaryGroups({
    app_costs: { 'app.cost_center': summary('app.cost_center.summary') },
    payment: { 'commerce.payment_texts': summary('payment') },
    emails: {},
    settings: { 'form.privacy': { key: 'privacy', parameters: { months: 12 } }, broken: { parameters: {} } },
  });

  assert.deepEqual(groups.map((group) => group.tab), ['settings', 'payment', 'app_costs']);
  assert.deepEqual(groups[0].sections, [{ section: 'form.privacy', key: 'privacy', parameters: { months: 12 } }]);
  assert.deepEqual(summaryGroups(null), []);
});

test('warnings carry the view and section where they are fixed', () => {
  const warnings = warningsOf({
    warnings: [
      { key: 'draft', tab: 'settings', section: 'form.general', parameters: {} },
      { key: 'step_problems', tab: 'steps', section: null, parameters: { count: 2 } },
      { key: 'host', tab: 'app_costs', section: 'app.cost_center', parameters: [] },
      { key: 'shop', tab: 'shop_settings', section: 'vat', parameters: { rate: '9' } },
      { tab: 'settings' },
    ],
  });

  assert.deepEqual(warnings, [
    { key: 'draft', parameters: {}, view: TAB_VIEWS.settings, attributes: null, section: 'form.general' },
    { key: 'step_problems', parameters: { count: 2 }, view: TAB_VIEWS.steps, attributes: null, section: null },
    { key: 'host', parameters: {}, view: null, attributes: null, section: 'app.cost_center' },
    { key: 'shop', parameters: { rate: '9' }, view: 'yiggle_form_wizard.shop_settings.details', attributes: { id: 'shop' }, section: 'vat' },
  ]);
  assert.deepEqual(warningsOf({}), []);
});

test('a form without steps is empty', () => {
  assert.equal(isEmptyForm({ hasSteps: false }), true);
  assert.equal(isEmptyForm({}), true);
  assert.equal(isEmptyForm({ hasSteps: true }), false);
});

test('blocks are read only when the server sent them', () => {
  assert.deepEqual(registrationsOf({ blocks: { registrations: { taken: 3, max: 10 } } }), { taken: 3, max: 10 });
  assert.deepEqual(registrationsOf({ blocks: { registrations: { taken: 3, max: null } } }), { taken: 3, max: null });
  assert.equal(registrationsOf({ blocks: {} }), null);

  const items = [{ id: 'a', createdAt: '2026-12-01T10:00:00+00:00', status: 'completed' }];
  assert.deepEqual(latestSubmissionsOf({ blocks: { latestSubmissions: { total: 7, items } } }), { total: 7, items });
  assert.equal(latestSubmissionsOf({ blocks: {} }), null);
});

test('a requested section opens once, and only that section', () => {
  requestOpen('form.privacy');
  assert.equal(takeOpenRequest('mail.sender'), false);
  assert.equal(takeOpenRequest('form.privacy'), true);
  assert.equal(takeOpenRequest('form.privacy'), false);
  requestOpen(null);
  assert.equal(takeOpenRequest('form.privacy'), false);
});
