import { randomUUID } from 'node:crypto';
import AxeBuilder from '@axe-core/playwright';
import { expect } from '@playwright/test';

const ADMIN_USER = process.env.HIVE_BROWSER_ADMIN_USER ?? 'admin';
const ADMIN_PASSWORD = process.env.HIVE_BROWSER_ADMIN_PASSWORD ?? 'admin';

/** Logs the page's browser context in to the Sulu admin; `page.request` then shares its session. */
export async function logInToAdmin(page) {
  const response = await page.request.post('/admin/login', {
    data: { username: ADMIN_USER, password: ADMIN_PASSWORD },
  });
  expect(response.ok(), await response.text()).toBeTruthy();
}

/** Creates a published form with one required text field per step and returns its id. */
export async function createForm(page, title, stepFields) {
  const response = await page.request.post('/admin/api/hive/forms', {
    data: {
      title,
      status: 'online',
      steps: stepFields.map(([stepTitle, label], index) => ({
        id: randomUUID(),
        type: 'step',
        title: stepTitle,
        fields: [{ type: 'text', name: `field${index + 1}`, label, required: true }],
      })),
    },
  });
  expect(response.status(), await response.text()).toBe(201);

  return (await response.json()).id;
}

/** Creates a published one-step form with a priced choice shown as radio buttons and returns its id. */
export async function createPricedForm(page, title, options) {
  const response = await page.request.post('/admin/api/hive/forms', {
    data: {
      title,
      status: 'online',
      showReceipt: true,
      steps: [{
        id: randomUUID(),
        type: 'step',
        title: 'Your ticket',
        fields: [{
          type: 'choice_with_price',
          name: 'ticket',
          label: 'Ticket',
          required: true,
          presentation: 'radio',
          taxCategory: 'standard',
          options: options.map(([label, price]) => ({ type: 'option', label, value: label.toLowerCase(), price })),
        }],
      }],
    },
  });
  expect(response.status(), await response.text()).toBe(201);

  return (await response.json()).id;
}

/** The form as the admin API returns it. */
export async function fetchForm(page, id) {
  const response = await page.request.get(`/admin/api/hive/forms/${id}`);
  expect(response.ok(), await response.text()).toBeTruthy();

  return response.json();
}

// Matches the nonce in host/templates/hive_browser_smoke.html.twig.
const STRICT_CSP = "default-src 'self'; script-src 'self' 'nonce-hive-browser-smoke'; style-src 'self' 'nonce-hive-browser-smoke'; img-src 'self' data:";

/**
 * Serves the host smoke page under the strict content security policy and returns the violations the page reports.
 * Turbo frame responses render into that page, so its policy covers every step.
 */
export async function withStrictCsp(page) {
  const violations = [];
  page.on('console', (message) => {
    if (message.type() === 'error' && message.text().includes('Content Security Policy')) {
      violations.push(message.text());
    }
  });
  await page.route('**/hive-browser-smoke/**', async (route) => {
    const response = await route.fetch();
    await route.fulfill({
      response,
      headers: { ...response.headers(), 'content-security-policy': STRICT_CSP },
    });
  });

  return violations;
}

/** Fails on serious or critical WCAG 2.2 AA issues inside the wizard. */
export async function expectAccessible(page, selector, state) {
  const { violations } = await new AxeBuilder({ page })
    .include(selector)
    // Drawn by Sulu inside our screens, not by us: CKEditor's toolbar and Sulu icons named by their icon class.
    .exclude('.ck-toolbar')
    .exclude('[aria-label^="su-"]')
    .withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa'])
    .analyze();
  const blocking = violations.filter(({ impact }) => impact === 'serious' || impact === 'critical');

  expect(
    blocking.map(({ id, help, nodes }) => `${id}: ${help} (${nodes.map(({ target }) => target.join(' ')).join(', ')})`),
    `axe on ${state}`,
  ).toEqual([]);
}
