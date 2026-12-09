import assert from 'node:assert/strict';
import { readdirSync, readFileSync } from 'node:fs';
import { test } from 'node:test';
import { fileURLToPath } from 'node:url';
import { gzipSync } from 'node:zlib';

// The admin JavaScript budget. AssetMapper serves these modules unchanged apart from import paths, so the sources are the measure.
const BUDGET_BYTES = 15 * 1024;
const ASSETS = new URL('../../assets/', import.meta.url);
const CONTROLLERS = new URL('controllers/', ASSETS);

const modules = (directory) =>
  readdirSync(fileURLToPath(directory), { recursive: true }).filter((file) => file.endsWith('.js'));

test('the website JavaScript of the bundle stays within 15 kB gzip per form page', () => {
  const sizes = modules(CONTROLLERS).map((file) => ({
    file,
    gzip: gzipSync(readFileSync(new URL(file, CONTROLLERS)), { level: 9 }).length,
  }));
  const total = sizes.reduce((sum, { gzip }) => sum + gzip, 0);

  assert.ok(
    total <= BUDGET_BYTES,
    `${total} bytes gzip exceeds ${BUDGET_BYTES}: ${sizes.map(({ file, gzip }) => `${file} ${gzip}`).join(', ')}`,
  );
});

test('every website controller loads lazily', () => {
  const { controllers } = JSON.parse(readFileSync(new URL('package.json', ASSETS), 'utf8')).symfony;

  for (const [name, controller] of Object.entries(controllers)) {
    assert.equal(controller.fetch, 'lazy', `${name} must use "fetch": "lazy"`);
  }
});
