import { expect, test } from '@playwright/test';
import { createForm, expectAccessible, fetchForm, logInToAdmin } from './support.mjs';

// The form *Settings* tab as one document with an index: keyboard walk, a refused and a successful save.

/** Presses Tab until the focused element matches, so every step is reachable without a mouse. */
async function tabTo(page, matches, description) {
  for (let presses = 0; presses < 150; presses += 1) {
    await page.keyboard.press('Tab');
    if (await page.evaluate(matches)) {
      return;
    }
  }
  throw new Error(`${description} cannot be reached with Tab.`);
}

const isPut = (id) => (response) => response.url().endsWith(`/admin/api/hive/forms/${id}`) && response.request().method() === 'PUT';

test('an editor walks the settings by keyboard, gets a refused save marked and then saves', async ({ page }) => {
  await logInToAdmin(page);
  const id = await createForm(page, 'Browser settings document', [['About you', 'Full name']]);

  await page.goto(`/admin/#/forms/${id}/details`);
  const index = page.getByRole('navigation', { name: 'Parts of these settings' });
  await expect(index).toBeVisible();
  await expect(index.getByText('For administrators')).toBeVisible();
  await expect(page.getByRole('status').filter({ hasText: 'Everything is saved' })).toBeVisible();
  await expectAccessible(page, '.yh-doc', 'the settings document');

  // The index jumps: Enter on *Privacy & security* moves focus to its heading.
  await tabTo(page, () => document.activeElement?.closest('nav') !== null
    && /Privacy/.test(document.activeElement?.textContent ?? ''), 'The privacy entry in the index');
  await page.keyboard.press('Enter');
  await expect(page.getByRole('heading', { name: 'Privacy & security' })).toBeFocused();

  // A refused save: a connection to a private address is marked at its field and in the index.
  await tabTo(page, () => document.activeElement?.closest('[data-field="webhooks"]') !== null
    && document.activeElement?.tagName === 'BUTTON', 'The add connection button');
  await page.keyboard.press('Enter');
  await expect(page.locator('[data-field="webhooks"] input[type="url"]')).toBeFocused();
  await page.keyboard.type('http://127.0.0.1/hook');
  await expect(page.getByRole('status').filter({ hasText: '1 part changed' })).toBeVisible();

  const refused = page.waitForResponse(isPut(id));
  await page.getByRole('button', { name: 'Save' }).click();
  expect((await refused).status()).toBe(422);
  await expect(index.getByText('Error')).toBeVisible();
  await expect(page.locator('[data-field="webhooks"] .yh-error')).toBeVisible();

  // Undo, then a successful save of a switch, by keyboard.
  await page.getByRole('button', { name: 'Undo changes' }).click();
  await expect(page.getByRole('status').filter({ hasText: 'Everything is saved' })).toBeVisible();

  await page.getByRole('switch', { name: 'Limit the number of registrations' }).focus();
  await page.keyboard.press('Space');
  await page.keyboard.press('Tab');
  await page.keyboard.type('25');
  await expect(index.getByText('Changed')).toBeVisible();

  const saved = page.waitForResponse(isPut(id));
  await page.getByRole('button', { name: 'Save' }).click();
  expect((await saved).ok()).toBeTruthy();
  await expect(page.getByRole('status').filter({ hasText: 'Everything is saved' })).toBeVisible();

  const form = await fetchForm(page, id);
  expect(form.maxRegistrations).toBe(25);
  expect(form.webhooks).toEqual([]);
});

test('an editor sees the mail without receivers and inserts data into a subject by keyboard', async ({ page }) => {
  await logInToAdmin(page);
  const id = await createForm(page, 'Browser settings emails', [['About you', 'Full name']]);

  await page.goto(`/admin/#/forms/${id}/email`);
  const index = page.getByRole('navigation', { name: 'Parts of these settings' });
  await expect(index.getByRole('link', { name: /Mail to your organisation.*Needs attention/ })).toBeVisible();
  await expectAccessible(page, '.yh-doc', 'the emails document');

  const subject = page.locator('[data-field="subject"]');
  await subject.locator('input').focus();
  await page.keyboard.press('Tab');
  await expect(subject.getByRole('button', { name: 'Insert data' })).toBeFocused();
  await page.keyboard.press('Enter');
  await page.keyboard.press('ArrowDown');
  await page.keyboard.press('Enter');
  await expect(subject.locator('input')).toHaveValue(/\{\{.+\}\}/);
  await expect(page.getByRole('status').filter({ hasText: '1 part changed' })).toBeVisible();
});
