import { readFile } from 'node:fs/promises';
import { createRequire } from 'node:module';
import { expect, test } from '@playwright/test';
import { expectAccessible } from './support.mjs';

// The base components of the admin on a fixture page: React from its UMD build, the UI kit straight from
// assets/, and Sulu's translate replaced by a stand-in, so no Sulu project is needed.
const ORIGIN = 'http://hive-fixture.test';
const UI = new URL('../../assets/admin/shared/ui/', import.meta.url);
const require = createRequire(import.meta.url);

const PAGE = `<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>Base components fixture</title>
<script type="importmap">{"imports": {"react": "/shim/react.js", "react-dom": "/shim/react-dom.js", "sulu-admin-bundle/utils": "/shim/sulu-utils.js"}}</script>
<script src="/vendor/react.js"></script>
<script src="/vendor/react-dom.js"></script>
<script type="module" src="/fixture.js"></script>
</head>
<body><main id="root"></main></body>
</html>`;

const FIXTURE = `import React, { useState } from 'react';
import ReactDOM from 'react-dom';
import Avatar from '/ui/Avatar.js';
import Badge from '/ui/Badge.js';
import Block from '/ui/Block.js';
import Button from '/ui/Button.js';
import Card from '/ui/Card.js';
import CopyChip from '/ui/CopyChip.js';
import FilterTokens from '/ui/FilterTokens.js';
import Note from '/ui/Note.js';
import Popover from '/ui/Popover.js';
import SearchField from '/ui/SearchField.js';
import Switch from '/ui/Switch.js';
import ViewChips from '/ui/ViewChips.js';

const h = React.createElement;

function Fixture() {
  const [view, setView] = useState('todo');
  const [filters, setFilters] = useState([{ id: 'distance', label: 'Distance: 10 km' }, { id: 'week', label: 'This week' }]);
  const [on, setOn] = useState(false);
  const [search, setSearch] = useState('');

  return h(Card, { as: 'section', 'aria-label': 'Base components' },
    h('h1', null, 'Base components'),
    h(SearchField, { id: 'search', label: 'Search people', value: search, onChange: setSearch }),
    h('p', null,
      h(Button, { variant: 'primary' }, 'Save'), ' ',
      h(Button, { variant: 'accent', icon: 'check' }, 'Mark as handled'), ' ',
      h(Button, null, 'Export'), ' ',
      h(Button, { variant: 'ghost', small: true }, 'Cancel'), ' ',
      h(Button, { variant: 'ghost', icon: 'more', iconOnly: true }, 'More actions')),
    h(ViewChips, { label: 'Views', active: view, onSelect: setView, views: [
      { id: 'todo', label: 'To do', count: 4 },
      { id: 'all', label: 'All', count: 1200 },
      { id: 'archive', label: 'Archive' },
    ] }),
    h(Popover, { label: 'Filter', icon: 'filter', title: 'Filter submissions' },
      ({ close }) => h('div', null,
        h('label', null, h('input', { type: 'checkbox' }), ' Paid only'),
        h(Button, { variant: 'primary', small: true, onClick: () => close() }, 'Apply'))),
    h(FilterTokens, { label: 'Active filters', filters, onRemove: (id) => setFilters(filters.filter((filter) => filter.id !== id)) }),
    h('p', null,
      h(Badge, { tone: 'accent' }, 'To do'), ' ',
      h(Badge, { tone: 'warning' }, 'Waiting for payment'), ' ',
      h(Badge, { tone: 'success' }, 'Paid'), ' ',
      h(Badge, { tone: 'danger' }, 'Failed'), ' ',
      h(Badge, { tone: 'info' }, 'New'), ' ',
      h(Badge, null, 'Cancelled')),
    h('p', null, h(Avatar, { name: 'Jan de Vries' }), ' Jan de Vries'),
    h(Block, { title: 'Answers', aside: h(CopyChip, { text: 'K7M4-Q2XP' }) }, h('p', null, 'Distance: 10 km')),
    h('p', null, h('span', { id: 'switch-label' }, 'Send a confirmation'), ' ',
      h(Switch, { checked: on, labelId: 'switch-label', onChange: setOn })),
    h(Note, { tone: 'info' }, 'Editors see this in the inbox.'),
    h(Note, { tone: 'attention' }, 'This form has no confirmation mail.'));
}

ReactDOM.render(h(Fixture), document.getElementById('root'));
`;

const SHIMS = {
  'react.js': 'const React = window.React;\nexport default React;\nexport const { Fragment, forwardRef, useEffect, useRef, useState } = React;\n',
  'react-dom.js': 'const ReactDOM = window.ReactDOM;\nexport default ReactDOM;\nexport const { createPortal, render } = ReactDOM;\n',
  'sulu-utils.js': `const texts = {
  'yiggle_hive.ui.remove_filter': (params) => 'Remove filter: ' + params.filter,
  'yiggle_hive.ui.copy': (params) => 'Copy ' + params.value,
  'yiggle_hive.ui.copied': () => 'Copied',
  'yiggle_hive.ui.clear_search': () => 'Clear search',
};
export const translate = (key, params = {}) => (texts[key] ? texts[key](params) : key);
`,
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
    // The UI kit imports its siblings without an extension, as Sulu's webpack resolves them.
    if (folder === 'ui' && /^[\w.]+$/.test(file)) {
      return js(await readFile(new URL(file.endsWith('.js') ? file : `${file}.js`, UI), 'utf8'));
    }

    return route.fulfill({ status: 404, body: '' });
  });
}

test.beforeEach(async ({ page }) => {
  await serveFixture(page);
  await page.goto(`${ORIGIN}/`);
  await expect(page.getByRole('heading', { name: 'Base components' })).toBeVisible();
});

test('the base components pass axe, closed and with the popover open', async ({ page }) => {
  await expectAccessible(page, 'main', 'closed');

  await page.getByRole('button', { name: 'Filter', exact: true }).click();
  const panel = page.getByRole('dialog', { name: 'Filter submissions' });
  await expect(panel).toBeVisible();
  // axe measures contrast as painted, so the opening fade has to end first.
  await panel.evaluate((element) => Promise.all(element.getAnimations().map((animation) => animation.finished)));
  await expectAccessible(page, 'main', 'popover open');
});

test('a view chip says which view is active', async ({ page }) => {
  const views = page.getByRole('group', { name: 'Views' });

  await expect(views.getByRole('button', { name: 'To do 4' })).toHaveAttribute('aria-pressed', 'true');
  await expect(views.getByRole('button', { name: 'All 999+' })).toHaveAttribute('aria-pressed', 'false');
  await views.getByRole('button', { name: 'Archive' }).click();
  await expect(views.getByRole('button', { name: 'Archive' })).toHaveAttribute('aria-pressed', 'true');
});

test('the popover closes on Escape and outside click, and focus returns on Escape', async ({ page }) => {
  const trigger = page.getByRole('button', { name: 'Filter', exact: true });
  const panel = page.getByRole('dialog', { name: 'Filter submissions' });

  await trigger.focus();
  await page.keyboard.press('Enter');
  await expect(trigger).toHaveAttribute('aria-expanded', 'true');
  await expect(panel.getByRole('checkbox', { name: 'Paid only' })).toBeFocused();
  await page.keyboard.press('Escape');
  await expect(panel).toBeHidden();
  await expect(trigger).toBeFocused();

  await trigger.click();
  await expect(panel).toBeVisible();
  await page.getByRole('heading', { name: 'Base components' }).click();
  await expect(panel).toBeHidden();
  await expect(trigger).toHaveAttribute('aria-expanded', 'false');

  await trigger.click();
  await panel.getByRole('button', { name: 'Apply' }).click();
  await expect(panel).toBeHidden();
  await expect(trigger).toBeFocused();
});

test('removing a filter names it and moves focus to the next one', async ({ page }) => {
  const filters = page.getByRole('list', { name: 'Active filters' });

  await filters.getByRole('button', { name: 'Remove filter: Distance: 10 km' }).click();
  await expect(filters.getByRole('listitem')).toHaveCount(1);
  await expect(filters.getByRole('button', { name: 'Remove filter: This week' })).toBeFocused();
});

test('motion is off when the editor asks for less', async ({ page }) => {
  await page.emulateMedia({ reducedMotion: 'reduce' });
  const button = page.getByRole('button', { name: 'Save' });

  expect(await button.evaluate((element) => getComputedStyle(element).transitionDuration)).toBe('0s');
});

test('the search field clears with its button and keeps focus in the field', async ({ page }) => {
  const field = page.getByRole('searchbox', { name: 'Search people' });

  await expect(page.getByRole('button', { name: 'Clear search' })).toHaveCount(0);
  await field.fill('jan');
  await page.getByRole('button', { name: 'Clear search' }).click();
  await expect(field).toHaveValue('');
  await expect(field).toBeFocused();
});

test('a copy chip copies its text and says so', async ({ page }) => {
  // The fixture is not a secure origin, so the browser offers no clipboard of its own.
  await page.evaluate(() => Object.defineProperty(navigator, 'clipboard', {
    configurable: true,
    value: { writeText: async (text) => { window.copiedText = text; } },
  }));

  await page.getByRole('button', { name: 'Copy K7M4-Q2XP' }).click();
  await expect(page.getByRole('status')).toHaveText('Copied');
  expect(await page.evaluate(() => window.copiedText)).toBe('K7M4-Q2XP');
});
