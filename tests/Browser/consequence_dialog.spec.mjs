import { readFile } from 'node:fs/promises';
import { createRequire } from 'node:module';
import { expect, test } from '@playwright/test';
import { expectAccessible } from './support.mjs';

// The admin's ConsequenceDialog on a fixture page: React from its UMD build, the UI kit straight from
// assets/, no Sulu project needed. The fixture action counts its calls and finishes when the test releases it.
const ORIGIN = 'http://hive-fixture.test';
const UI = new URL('../../assets/admin/shared/ui/', import.meta.url);
const require = createRequire(import.meta.url);

const PAGE = `<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>ConsequenceDialog fixture</title>
<script type="importmap">{"imports": {"react": "/shim/react.js", "react-dom": "/shim/react-dom.js"}}</script>
<script src="/vendor/react.js"></script>
<script src="/vendor/react-dom.js"></script>
<script type="module" src="/fixture.js"></script>
</head>
<body><div id="root"></div></body>
</html>`;

const FIXTURE = `import React, { useState } from 'react';
import ReactDOM from 'react-dom';
import ConsequenceDialog from '/ui/ConsequenceDialog.js';

const h = React.createElement;
window.fwCalls = 0;

function refund() {
  window.fwCalls += 1;
  return new Promise((resolve) => {
    window.fwRelease = resolve;
  });
}

function Fixture() {
  const [open, setOpen] = useState(false);

  return h(React.Fragment, null,
    h('button', { type: 'button', onClick: () => setOpen(true) }, 'Refund this order'),
    h(ConsequenceDialog, {
      open,
      title: 'Refund this order?',
      consequences: ['Jan de Vries gets € 45,00 back on the card they paid with.', 'A credit note is sent to them.'],
      irreversibleText: 'A refund cannot be undone.',
      action: 'Refund',
      amount: { amount: 4500, currency: 'EUR', locale: 'nl-NL' },
      cancelText: 'Cancel',
      errorText: 'The refund failed. Please try again.',
      onConfirm: () => refund().then(() => setOpen(false)),
      onCancel: () => setOpen(false),
    }));
}

ReactDOM.render(h(Fixture), document.getElementById('root'));
`;

const SHIMS = {
  'react.js': 'const React = window.React;\nexport default React;\nexport const { Fragment, useEffect, useRef, useState } = React;\n',
  'react-dom.js': 'const ReactDOM = window.ReactDOM;\nexport default ReactDOM;\nexport const { createPortal, render } = ReactDOM;\n',
};

const VENDOR = {
  'react.js': require.resolve('react/umd/react.development.js'),
  'react-dom.js': require.resolve('react-dom/umd/react-dom.development.js'),
};

async function serveFixture(page) {
  await page.route(`${ORIGIN}/**`, async (route) => {
    const { pathname } = new URL(route.request().url());
    const js = (body) => route.fulfill({ contentType: 'text/javascript', body });
    if (pathname === '/') {
      return route.fulfill({ contentType: 'text/html', body: PAGE });
    }
    if (pathname === '/fixture.js') {
      return js(FIXTURE);
    }
    const [, folder, file] = pathname.split('/');
    if (folder === 'shim' && SHIMS[file]) {
      return js(SHIMS[file]);
    }
    if (folder === 'vendor' && VENDOR[file]) {
      return js(await readFile(VENDOR[file], 'utf8'));
    }
    // The UI kit imports siblings without an extension, as Sulu's webpack resolves them.
    if (folder === 'ui' && /^[\w.]+$/.test(file)) {
      return js(await readFile(new URL(file.endsWith('.js') ? file : `${file}.js`, UI), 'utf8'));
    }

    return route.fulfill({ status: 404, body: '' });
  });
}

test('the consequence dialog is used with the keyboard only and never confirms twice', async ({ page }) => {
  const errors = [];
  page.on('pageerror', (error) => errors.push(error.message));
  await serveFixture(page);
  await page.goto(`${ORIGIN}/`);

  const opener = page.getByRole('button', { name: 'Refund this order' });
  const dialog = page.getByRole('dialog', { name: 'Refund this order?' });
  const cancel = dialog.getByRole('button', { name: 'Cancel' });
  const confirm = dialog.getByRole('button', { name: /^Refund €\s45,00$/ });

  await page.keyboard.press('Tab');
  await expect(opener).toBeFocused();
  await page.keyboard.press('Enter');
  await expect(dialog).toBeVisible();
  await expect(dialog).toContainText('A refund cannot be undone.');
  await expect(cancel).toBeFocused();
  await expectAccessible(page, '[role="dialog"]', 'consequence dialog');

  await page.keyboard.press('Tab');
  await expect(confirm).toBeFocused();
  await page.keyboard.press('Tab');
  await expect(cancel).toBeFocused();
  await page.keyboard.press('Shift+Tab');
  await expect(confirm).toBeFocused();

  await page.keyboard.press('Escape');
  await expect(dialog).toBeHidden();
  await expect(opener).toBeFocused();
  expect(await page.evaluate(() => window.fwCalls)).toBe(0);

  await page.keyboard.press('Enter');
  await page.keyboard.press('Tab');
  await expect(confirm).toBeFocused();
  await page.keyboard.press('Enter');
  await page.keyboard.press('Enter');
  await expect(confirm).toBeDisabled();
  await expect(cancel).toBeDisabled();
  await page.keyboard.press('Escape');
  await page.keyboard.press('Tab');
  await page.keyboard.press('Enter');
  await expect(dialog).toBeVisible();
  expect(await page.evaluate(() => window.fwCalls)).toBe(1);

  await page.evaluate(() => window.fwRelease());
  await expect(dialog).toBeHidden();
  await expect(opener).toBeFocused();
  expect(await page.evaluate(() => window.fwCalls)).toBe(1);
  expect(errors).toEqual([]);
});
