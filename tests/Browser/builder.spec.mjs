import { expect, test } from '@playwright/test';
import { createForm, fetchForm, logInToAdmin } from './support.mjs';

test('an editor adds a field in the admin builder and saves it', async ({ page }) => {
  await logInToAdmin(page);
  const id = await createForm(page, 'Browser smoke builder', [['About you', 'Full name']]);

  await page.goto(`/admin/#/forms/${id}/steps`);
  await page.getByRole('button', { name: 'Add field' }).click();
  await page.getByRole('group', { name: 'Add field' }).locator('li button').first().click();

  const saved = page.waitForResponse((response) => response.url().includes(`/admin/api/hive/forms/${id}`)
    && response.request().method() === 'PUT');
  await page.getByRole('button', { name: 'Save' }).click();
  expect((await saved).ok()).toBeTruthy();

  const form = await fetchForm(page, id);
  expect(form.steps[0].fields).toHaveLength(2);
});
