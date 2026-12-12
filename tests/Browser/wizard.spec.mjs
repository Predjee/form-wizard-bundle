import { expect, test } from '@playwright/test';
import { createForm, createPricedForm, expectAccessible, logInToAdmin, withStrictCsp } from './support.mjs';

// The page comes from tests/Browser/host: a Twig page that embeds the form with hive_form(), as a host does.
// It runs under the strict content security policy, with an axe check on every state the visitor sees.
test('a visitor completes a two-step form inside its Turbo frame', async ({ page }) => {
  await logInToAdmin(page);
  const id = await createForm(page, 'Browser smoke wizard', [['About you', 'Full name'], ['Where', 'City']]);
  await page.context().clearCookies();

  const cspViolations = await withStrictCsp(page);
  const wizard = `turbo-frame#hive-frame-${id}`;
  await page.goto(`/hive-browser-smoke/${id}`);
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
  await expect(frame.locator('[data-hive-error-summary]')).toBeFocused();
  await expectAccessible(page, wizard, 'step 2 with errors');

  await city.fill('London');
  // As a visitor would: the corrected field settles before the click, so the button does not move under it.
  await expect(city).not.toHaveAttribute('aria-invalid', /.*/);
  await frame.getByRole('button', { name: 'Submit' }).click();

  await expect(frame.getByText('Thank you')).toBeVisible();
  await expectAccessible(page, wizard, 'the success message');
  expect(await page.evaluate(() => window.fwSamePage)).toBe(true);
  expect(cspViolations).toEqual([]);
});

// The server renders the order summary and streams it; the total reaches screen readers through the live region.
test('the order summary announces a new total without breaking the CSP', async ({ page }) => {
  await logInToAdmin(page);
  const id = await createPricedForm(page, 'Browser smoke order summary', [['Adult', 25], ['Child', 12.5]]);
  await page.context().clearCookies();

  const cspViolations = await withStrictCsp(page);
  const wizard = `turbo-frame#hive-frame-${id}`;
  await page.goto(`/hive-browser-smoke/${id}`);
  const frame = page.locator(wizard);
  await expect(frame.locator('.hive-order-summary').first()).toBeVisible();

  await frame.getByLabel('Adult').check();
  const announcer = page.locator('#hive-receipt-announcer');
  await expect(announcer).toHaveAttribute('aria-live', 'polite');
  await expect(announcer).toContainText('25.00');

  await frame.getByLabel('Child').check();
  await expect(announcer).toContainText('12.50');
  await expect(frame.locator('#hive-receipt-container .hive-receipt-total-value')).toContainText('12.50');
  await expectAccessible(page, wizard, 'the order summary after a live update');
  expect(cspViolations).toEqual([]);
});
