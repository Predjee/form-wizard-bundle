import { expect, test } from '@playwright/test';
import { createForm, logInToAdmin } from './support.mjs';

// The page comes from tests/Browser/host: a Twig page that embeds the form with form_wizard(), as a host does.
test('a visitor completes a two-step form inside its Turbo frame', async ({ page }) => {
  await logInToAdmin(page);
  const id = await createForm(page, 'Browser smoke wizard', [['About you', 'Full name'], ['Where', 'City']]);
  await page.context().clearCookies();

  await page.goto(`/fw-browser-smoke/${id}`);
  const frame = page.locator(`turbo-frame#wizard-frame-${id}`);
  await expect(frame).toBeVisible();
  // A full page load would drop this marker; Turbo frame navigation keeps it.
  await page.evaluate(() => { window.fwSamePage = true; });

  await frame.getByLabel('Full name').fill('Ada Lovelace');
  await frame.getByRole('button', { name: 'Next' }).click();

  const city = frame.getByLabel('City');
  await expect(city).toBeVisible();
  await city.fill('London');
  await frame.getByRole('button', { name: 'Submit' }).click();

  await expect(frame.getByText('Thank you')).toBeVisible();
  expect(await page.evaluate(() => window.fwSamePage)).toBe(true);
});
