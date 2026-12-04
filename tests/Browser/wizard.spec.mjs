import { expect, test } from '@playwright/test';
import { createForm, expectAccessible, logInToAdmin, withStrictCsp } from './support.mjs';

// The page comes from tests/Browser/host: a Twig page that embeds the form with form_wizard(), as a host does.
// It runs under the strict CSP of ADR 020, with an axe check on every state the visitor sees.
test('a visitor completes a two-step form inside its Turbo frame', async ({ page }) => {
  await logInToAdmin(page);
  const id = await createForm(page, 'Browser smoke wizard', [['About you', 'Full name'], ['Where', 'City']]);
  await page.context().clearCookies();

  const cspViolations = await withStrictCsp(page);
  const wizard = `turbo-frame#wizard-frame-${id}`;
  await page.goto(`/fw-browser-smoke/${id}`);
  const frame = page.locator(wizard);
  await expect(frame).toBeVisible();
  await expectAccessible(page, wizard, 'step 1');
  // A full page load would drop this marker; Turbo frame navigation keeps it.
  await page.evaluate(() => { window.fwSamePage = true; });

  await frame.getByLabel('Full name').fill('Ada Lovelace');
  await frame.getByRole('button', { name: 'Next' }).click();

  const city = frame.getByLabel('City');
  await expect(city).toBeVisible();
  await expectAccessible(page, wizard, 'step 2');

  // Without the browser's own check the server answers, as it does for a visitor without JavaScript.
  await city.evaluate((input) => input.removeAttribute('required'));
  await frame.getByRole('button', { name: 'Submit' }).click();
  await expect(frame.locator('[data-yw-error-summary]')).toBeFocused();
  await expectAccessible(page, wizard, 'step 2 with errors');

  await city.fill('London');
  await frame.getByRole('button', { name: 'Submit' }).click();

  await expect(frame.getByText('Thank you')).toBeVisible();
  await expectAccessible(page, wizard, 'the success message');
  expect(await page.evaluate(() => window.fwSamePage)).toBe(true);
  expect(cspViolations).toEqual([]);
});
