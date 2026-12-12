import { expect, test } from '@playwright/test';
import { createForm, expectAccessible, logInToAdmin } from './support.mjs';

// axe on every Yiggle Hive screen: only the part each screen draws itself, marked with data-hive-screen,
// so findings in Sulu's own chrome do not hide ours. Shop settings need Commerce in the host project.

const formScreens = [
  ['overview', 'overview', 'overview'],
  ['steps', 'builder', 'builder'],
  ['details', 'settings', 'settings tab'],
  ['email', 'settings', 'emails tab'],
  ['submissions', 'inbox', 'inbox'],
];

// A choice question without choices cannot be answered, and axe does not notice an empty fieldset.
async function expectFilledChoices(page) {
  for (const group of await page.locator('.yh-choices, .yh-pills').all()) {
    await expect(group.locator('input[type="radio"]').first()).toBeVisible();
  }
}

test('every screen of a form passes axe', async ({ page }) => {
  await logInToAdmin(page);
  const id = await createForm(page, 'Browser screens', [['About you', 'Full name']]);

  for (const [path, screen, name] of formScreens) {
    await page.goto(`/admin/#/forms/${id}/${path}`);
    await expect(page.locator(`[data-hive-screen="${screen}"]`)).toBeVisible();
    await expectAccessible(page, `[data-hive-screen="${screen}"]`, name);
    await expectFilledChoices(page);
  }
});

test('the processing dashboard, the shop screens and the payment tab pass axe', async ({ page }) => {
  await logInToAdmin(page);

  await page.goto('/admin/#/form-processing/overview');
  await expect(page.locator('[data-hive-screen="processing"]')).toBeVisible();
  await expectAccessible(page, '[data-hive-screen="processing"]', 'processing dashboard');

  await page.goto('/admin/#/shop-settings/details?id=shop');
  await expect(page.locator('[data-hive-screen="settings"]')).toBeVisible();
  await expectAccessible(page, '[data-hive-screen="settings"]', 'shop settings');

  const id = await createForm(page, 'Browser shop screens', [['About you', 'Full name']]);
  // A form without prices asks no payment questions; the discount screens open on the kind of discount.
  for (const [path, name, choices] of [[`/forms/${id}/payment`, 'payment tab', false], ['/discount-codes/add', 'new discount code', true], ['/discount-code-series/add', 'new code series', true]]) {
    await page.goto(`/admin/#${path}`);
    await expect(page.locator('[data-hive-screen="settings"] .yh-section').first()).toBeVisible();
    if (choices) {
      await expect(page.locator('.yh-choices, .yh-pills').first()).toBeVisible();
    }
    await expectFilledChoices(page);
    await expect(page.locator('.yh-error')).toHaveCount(0);
    await expectAccessible(page, '[data-hive-screen="settings"]', name);
  }

  await page.goto('/admin/#/discount-codes');
  await page.getByRole('button', { name: /add|toevoegen/i }).first().click();
  await expect(page.locator('[data-hive-screen="discount-kind"]')).toBeVisible();
  await expectFilledChoices(page);
  await expectAccessible(page, '[data-hive-screen="discount-kind"]', 'discount kind choice');
});

test('the export dialog passes axe with an answer filter', async ({ page }) => {
  await logInToAdmin(page);
  const id = await createForm(page, 'Browser export dialog', [['About you', 'Full name']]);

  await page.goto(`/admin/#/forms/${id}/submissions`);
  await page.getByRole('button', { name: 'Download list' }).click();
  const dialog = page.getByRole('dialog');
  await expect(dialog.getByRole('group', { name: 'File type' })).toBeVisible();
  await dialog.getByRole('button', { name: 'Add a field filter' }).click();
  await dialog.getByRole('combobox', { name: 'Field' }).selectOption({ label: 'Full name' });
  await expectAccessible(page, '[role="dialog"]', 'export dialog');
});

// Guards the overview's data path: a fresh form mails the organisation but has nobody to mail to.
test('the overview names the missing receivers under needs attention', async ({ page }) => {
  await logInToAdmin(page);
  const id = await createForm(page, 'Browser overview warnings', [['About you', 'Full name']]);

  await page.goto(`/admin/#/forms/${id}/overview`);
  const attention = page.getByRole('region', { name: 'Needs your attention' });
  await expect(attention.getByRole('listitem').filter({ hasText: 'Nobody receives the mail for your organisation.' })).toHaveCount(1);
  await expect(attention.getByText('Nothing needs your attention.')).toHaveCount(0);
});

// The test host never fails a message, so its list of failed messages shows the empty state.
test('an empty list says what is missing and passes axe', async ({ page }) => {
  await logInToAdmin(page);

  await page.goto('/admin/#/form-processing/failed');
  const empty = page.locator('.yh-empty');
  await expect(empty.getByText('Nothing failed')).toBeVisible();
  await expectAccessible(page, '.yh-empty', 'empty list');
});

test('discount codes have their own menu item and a filled-in code saves without stale errors', async ({ page }) => {
  await logInToAdmin(page);

  await page.goto('/admin/#/discount-codes/add');
  await expect(page.locator('[data-hive-screen="settings"]')).toBeVisible();
  await expect(page.getByRole('navigation', { name: 'Parts of these settings' })).toHaveCount(0);

  await page.locator('[data-field="code"] input').fill(`BROWSER-${Date.now()}`);
  await page.locator('[data-field="type"]').getByRole('radio', { name: 'Fixed amount' }).check();
  await page.locator('[data-field="value"] input').fill('5');
  await expect(page.getByText('This field must have a value')).toHaveCount(0);

  const created = page.waitForResponse((response) => response.url().endsWith('/admin/api/hive/discount-codes') && response.request().method() === 'POST');
  await page.getByRole('button', { name: 'Save' }).click();
  expect((await created).ok()).toBeTruthy();
});
