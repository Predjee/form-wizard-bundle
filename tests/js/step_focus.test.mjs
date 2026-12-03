import assert from 'node:assert/strict';
import { test } from 'node:test';
import { stepAnnouncement, stepFocusTarget } from '../../assets/controllers/submission/step_focus.js';

const element = (attributes = {}) => ({
  getAttribute: (name) => attributes[name] ?? null,
});

const frame = (elements) => ({
  querySelector: (selector) => elements[selector] ?? null,
});

const heading = element({ 'data-yw-step-heading': '', 'data-yw-step-announcement': 'Step 2 of 3: Your details' });
const summary = element({ 'data-yw-error-summary': '' });

test('after a step change focus goes to the step heading', () => {
  const root = frame({ '[data-yw-step-heading]': heading });

  assert.equal(stepFocusTarget(root), heading);
});

test('after a failed validation focus goes to the error summary', () => {
  const root = frame({ '[data-yw-step-heading]': heading, '[data-yw-error-summary]': summary });

  assert.equal(stepFocusTarget(root), summary);
});

test('end states without heading or summary keep focus where it is', () => {
  assert.equal(stepFocusTarget(frame({})), null);
});

test('the step heading announces its position and title', () => {
  assert.equal(stepAnnouncement(heading), 'Step 2 of 3: Your details');
});

test('the error summary and a missing target announce nothing', () => {
  assert.equal(stepAnnouncement(summary), '');
  assert.equal(stepAnnouncement(null), '');
});
