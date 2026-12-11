import { readFile } from 'node:fs/promises';
import { createRequire } from 'node:module';
import { expect, test } from '@playwright/test';
import { expectAccessible } from './support.mjs';

// The inbox's refund dialog on a fixture page, keyboard only: React from its UMD build, the dialog and the
// UI kit straight from assets/, Sulu's translate as a shim and the refund endpoints answered by the test. No Sulu
// project needed, so it runs wherever Playwright runs.
const ORIGIN = 'http://hive-fixture.test';
const ADMIN = new URL('../../assets/admin/', import.meta.url);
const ENDPOINT = '/admin/api/hive/submissions/sub-1/refund';
const require = createRequire(import.meta.url);

const PAGE = `<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>Refund dialog fixture</title>
<script type="importmap">{"imports": {
  "react": "/shim/react.js",
  "react-dom": "/shim/react-dom.js",
  "sulu-admin-bundle/utils": "/shim/sulu-utils.js"
}}</script>
<script src="/vendor/react.js"></script>
<script src="/vendor/react-dom.js"></script>
<script type="module" src="/fixture.js"></script>
</head>
<body><div id="root"></div></body>
</html>`;

const FIXTURE = `import React, { useState } from 'react';
import ReactDOM from 'react-dom';
import RefundDialog from '/admin/ordering/refund/RefundDialog.js';

const h = React.createElement;
window.fwDone = [];

function Fixture() {
  const [open, setOpen] = useState(false);

  return h(React.Fragment, null,
    h('button', { type: 'button', onClick: () => setOpen(true) }, 'Refund money…'),
    open ? h(RefundDialog, {
      endpoint: '${ENDPOINT}',
      onClose: () => setOpen(false),
      onDone: (message) => {
        window.fwDone.push(message);
        setOpen(false);
      },
    }) : null);
}

ReactDOM.render(h(Fixture), document.getElementById('root'));
`;

const TEXTS = {
  'yiggle_hive.commerce.refund.dialog.title': 'Refund money',
  'yiggle_hive.commerce.refund.dialog.what': 'What goes back to the customer?',
  'yiggle_hive.commerce.refund.dialog.everything': 'Everything that is left',
  'yiggle_hive.commerce.refund.dialog.part': 'Part of it',
  'yiggle_hive.commerce.refund.dialog.left': '{left} of {quantity} left',
  'yiggle_hive.commerce.refund.dialog.credit_note': 'A credit note is created.',
  'yiggle_hive.commerce.refund.dialog.mail': 'The customer gets a mail that the money is on its way.',
  'yiggle_hive.commerce.refund.dialog.irreversible': 'This cannot be undone.',
  'yiggle_hive.commerce.refund.dialog.confirm': 'Refund',
  'yiggle_hive.commerce.refund.dialog.cancel': 'Cancel',
  'yiggle_hive.commerce.refund.dialog.calculating': 'Working out the amount…',
  'yiggle_hive.commerce.refund.dialog.load_error': 'The refund could not be prepared.',
  'yiggle_hive.commerce.refund.dialog.error': 'The refund did not go through. Please try again.',
  'yiggle_hive.commerce.refund.errors.nothing_selected': 'Choose what to refund.',
};

const SHIMS = {
  'react.js': 'const React = window.React;\nexport default React;\nexport const { Fragment, useEffect, useMemo, useRef, useState } = React;\n',
  'react-dom.js': 'const ReactDOM = window.ReactDOM;\nexport default ReactDOM;\nexport const { createPortal, render } = ReactDOM;\n',
  'sulu-utils.js': `const TEXTS = ${JSON.stringify(TEXTS)};
export function translate(key, parameters = {}) {
  return Object.entries(parameters).reduce((text, [name, value]) => text.replaceAll('{' + name + '}', String(value)), TEXTS[key] ?? key);
}
`,
};

const VENDOR = {
  'react.js': require.resolve('react/umd/react.development.js'),
  'react-dom.js': require.resolve('react-dom/umd/react-dom.development.js'),
};

const OPTIONS = {
  currency: 'EUR',
  locale: 'nl-NL',
  lines: [
    { key: 0, label: 'Ticket', quantity: 2, left: 2 },
    { key: 1, label: 'Book', quantity: 1, left: 1 },
  ],
  consequences: { creditNote: true, mail: true },
};

// What the server would work out: € 10,00 per ticket and € 8,00 for the book.
function previewOf(url) {
  const ticket = Number(url.searchParams.get('quantities[0]') ?? 0);
  const book = Number(url.searchParams.get('quantities[1]') ?? 0);
  const all = !url.search;
  const cents = all ? 2800 : ticket * 1000 + book * 800;
  const amount = `€ ${(cents / 100).toFixed(2).replace('.', ',')}`;

  return { amount: cents, currency: 'EUR', locale: 'nl-NL', sentence: `${amount} goes back to the customer's bank account.`, completesOrder: all };
}

async function serveFixture(page, posts, releases) {
  await page.route(`${ORIGIN}/**`, async (route) => {
    const request = route.request();
    const url = new URL(request.url());
    const { pathname } = url;
    const js = (body) => route.fulfill({ contentType: 'text/javascript', body });
    const json = (body, status = 200) => route.fulfill({ status, contentType: 'application/json', body: JSON.stringify(body) });

    if (pathname === '/') {
      return route.fulfill({ contentType: 'text/html', body: PAGE });
    }
    if (pathname === '/fixture.js') {
      return js(FIXTURE);
    }
    if (pathname === ENDPOINT && request.method() === 'GET') {
      return json(OPTIONS);
    }
    if (pathname === `${ENDPOINT}/preview`) {
      return json(previewOf(url));
    }
    if (pathname === ENDPOINT && request.method() === 'POST') {
      posts.push(request.postDataJSON());
      // The test releases the answer, so it can try a second confirm while the first is on its way.
      await new Promise((resolve) => releases.push(resolve));
      return json({ status: 'refunded', message: '€ 10,00 has been refunded.' });
    }
    const [, folder, ...rest] = pathname.split('/');
    const file = rest.join('/');
    if (folder === 'shim' && SHIMS[file]) {
      return js(SHIMS[file]);
    }
    if (folder === 'vendor' && VENDOR[file]) {
      return js(await readFile(VENDOR[file], 'utf8'));
    }
    // The admin modules import siblings without an extension, as Sulu's webpack resolves them.
    if (folder === 'admin' && /^[\w/.-]+$/.test(file) && !file.includes('..')) {
      return js(await readFile(new URL(file.endsWith('.js') ? file : `${file}.js`, ADMIN), 'utf8'));
    }

    return route.fulfill({ status: 404, body: '' });
  });
}

test('the refund dialog is used with the keyboard only and posts the selection once, never an amount', async ({ page }) => {
  const errors = [];
  const posts = [];
  const releases = [];
  page.on('pageerror', (error) => errors.push(error.message));
  await serveFixture(page, posts, releases);
  await page.goto(`${ORIGIN}/`);

  const opener = page.getByRole('button', { name: 'Refund money…' });
  const dialog = page.getByRole('dialog', { name: 'Refund money' });
  const cancel = dialog.getByRole('button', { name: 'Cancel' });
  const everything = dialog.getByRole('radio', { name: 'Everything that is left' });
  const part = dialog.getByRole('radio', { name: 'Part of it' });
  const tickets = dialog.getByRole('spinbutton', { name: 'Ticket' });

  await page.keyboard.press('Tab');
  await expect(opener).toBeFocused();
  await page.keyboard.press('Enter');
  await expect(dialog).toBeVisible();
  await expect(cancel).toBeFocused();
  await expect(dialog).toContainText('€ 28,00 goes back to the customer\'s bank account.');
  await expect(dialog).toContainText('A credit note is created.');
  await expect(dialog).toContainText('This cannot be undone.');
  await expect(dialog.getByRole('button', { name: /^Refund €\s28,00$/ })).toBeEnabled();

  // Escape closes without a refund and gives focus back to the button.
  await page.keyboard.press('Escape');
  await expect(dialog).toBeHidden();
  await expect(opener).toBeFocused();

  await page.keyboard.press('Enter');
  await expect(cancel).toBeFocused();
  await expect(dialog.getByRole('button', { name: /^Refund €\s28,00$/ })).toBeEnabled();
  // Tab wraps inside the dialog: the checked radio, then Cancel and Refund, then back to the radio.
  await page.keyboard.press('Tab');
  await expect(dialog.getByRole('button', { name: /^Refund/ })).toBeFocused();
  await page.keyboard.press('Tab');
  await expect(everything).toBeFocused();

  // Arrow keys choose "Part of it"; nothing is chosen yet, so Refund waits.
  await page.keyboard.press('ArrowDown');
  await expect(part).toBeChecked();
  await expect(dialog).toContainText('Choose what to refund.');
  await expect(dialog.getByRole('button', { name: 'Refund' })).toBeDisabled();

  await page.keyboard.press('Tab');
  await expect(tickets).toBeFocused();
  await page.keyboard.press('ArrowUp');
  await expect(tickets).toHaveValue('1');
  const confirm = dialog.getByRole('button', { name: /^Refund €\s10,00$/ });
  await expect(confirm).toBeEnabled();
  await expect(dialog).toContainText('€ 10,00 goes back to the customer\'s bank account.');
  await expectAccessible(page, '[role="dialog"]', 'refund dialog with part of it chosen');

  // Book, Cancel, Refund.
  await page.keyboard.press('Tab');
  await page.keyboard.press('Tab');
  await page.keyboard.press('Tab');
  await expect(confirm).toBeFocused();
  await page.keyboard.press('Enter');
  await page.keyboard.press('Enter');
  await expect(confirm).toBeDisabled();
  await expect(tickets).toBeDisabled();
  await page.keyboard.press('Escape');
  await expect(dialog).toBeVisible();

  await expect.poll(() => releases.length).toBe(1);
  releases[0]();
  await expect(dialog).toBeHidden();
  await expect(opener).toBeFocused();

  expect(posts).toHaveLength(1);
  expect(posts[0].quantities).toEqual({ 0: 1 });
  expect(posts[0].idempotencyKey).toMatch(/^[0-9a-f]{32}$/);
  expect(Object.keys(posts[0]).sort()).toEqual(['idempotencyKey', 'quantities', 'releasePlaces']);
  expect(posts[0].releasePlaces).toBe(false);
  expect(await page.evaluate(() => window.fwDone)).toEqual(['€ 10,00 has been refunded.']);
  expect(errors).toEqual([]);
});
