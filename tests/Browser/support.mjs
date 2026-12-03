import { randomUUID } from 'node:crypto';
import { expect } from '@playwright/test';

const ADMIN_USER = process.env.FW_BROWSER_ADMIN_USER ?? 'admin';
const ADMIN_PASSWORD = process.env.FW_BROWSER_ADMIN_PASSWORD ?? 'admin';

/** Logs the page's browser context in to the Sulu admin; `page.request` then shares its session. */
export async function logInToAdmin(page) {
  const response = await page.request.post('/admin/login', {
    data: { username: ADMIN_USER, password: ADMIN_PASSWORD },
  });
  expect(response.ok(), await response.text()).toBeTruthy();
}

/** Creates a published form with one required text field per step and returns its id. */
export async function createForm(page, title, stepFields) {
  const response = await page.request.post('/admin/api/fw/forms', {
    data: {
      title,
      published: true,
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

/** The form as the admin API returns it. */
export async function fetchForm(page, id) {
  const response = await page.request.get(`/admin/api/fw/forms/${id}`);
  expect(response.ok(), await response.text()).toBeTruthy();

  return response.json();
}
