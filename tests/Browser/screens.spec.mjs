import { expect, test } from '@playwright/test';
import { createForm, expectAccessible, logInToAdmin } from './support.mjs';

// axe on every Yiggle Hive screen (FW-1017): only the part each screen draws itself, marked with data-hive-screen,
// so findings in Sulu's own chrome do not hide ours. Shop settings need Commerce in the host project.

const formScreens = [
  ['overview', 'overview', 'overview'],
  ['steps', 'builder', 'builder'],
  ['details', 'settings', 'settings tab'],
  ['email', 'settings', 'emails tab'],
  ['submissions', 'inbox', 'inbox'],
];

test('every screen of a form passes axe', async ({ page }) => {
  await logInToAdmin(page);
  const id = await createForm(page, 'Browser screens', [['About you', 'Full name']]);

  for (const [path, screen, name] of formScreens) {
    await page.goto(`/admin/#/forms/${id}/${path}`);
    await expect(page.locator(`[data-hive-screen="${screen}"]`)).toBeVisible();
    await expectAccessible(page, `[data-hive-screen="${screen}"]`, name);
  }
});

test('the processing dashboard and the shop settings pass axe', async ({ page }) => {
  await logInToAdmin(page);

  await page.goto('/admin/#/form-processing/overview');
  await expect(page.locator('[data-hive-screen="processing"]')).toBeVisible();
  await expectAccessible(page, '[data-hive-screen="processing"]', 'processing dashboard');

  await page.goto('/admin/#/shop-settings/details');
  await expect(page.locator('[data-hive-screen="settings"]')).toBeVisible();
  await expectAccessible(page, '[data-hive-screen="settings"]', 'shop settings');
});
