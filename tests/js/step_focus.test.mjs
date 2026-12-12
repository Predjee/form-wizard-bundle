import assert from 'node:assert/strict';
import { test } from 'node:test';
import { stepAnnouncement, stepFocusTarget } from '../../assets/controllers/submission/step_focus.js';

const element = (attributes = {}, shown = true) => ({
  getAttribute: (name) => attributes[name] ?? null,
  checkVisibility: () => shown,
});

const frame = (elements) => ({
  querySelector: (selector) => [elements[selector] ?? []].flat()[0] ?? null,
  querySelectorAll: (selector) => [elements[selector] ?? []].flat(),
});

const heading = element({ 'data-hive-step-heading': '', 'data-hive-step-announcement': 'Step 2 of 3: Your details' });
const summary = element({ 'data-hive-error-summary': '' });

test('after a step change focus goes to the step heading', () => {
  const root = frame({ '[data-hive-step-heading]': heading });

  assert.equal(stepFocusTarget(root), heading);
});

test('after a failed validation focus goes to the error summary', () => {
  const root = frame({ '[data-hive-step-heading]': heading, '[data-hive-error-summary]': summary });

  assert.equal(stepFocusTarget(root), summary);
});

test('a sold-out message in the hidden sidebar gives way to the shown one', () => {
  const hiddenSoldOut = element({ 'data-hive-error-summary': '' }, false);
  const shownSoldOut = element({ 'data-hive-error-summary': '' });
  const root = frame({ '[data-hive-step-heading]': heading, '[data-hive-error-summary]': [hiddenSoldOut, shownSoldOut] });

  assert.equal(stepFocusTarget(root), shownSoldOut);
});

test('a sold-out message nobody can see leaves focus on the step heading', () => {
  const root = frame({ '[data-hive-step-heading]': heading, '[data-hive-error-summary]': [element({}, false)] });

  assert.equal(stepFocusTarget(root), heading);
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
