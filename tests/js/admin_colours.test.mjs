import assert from 'node:assert/strict';
import { readdirSync, readFileSync } from 'node:fs';
import { test } from 'node:test';
import { fileURLToPath } from 'node:url';

// The admin's colours come from one palette, so a screen cannot drift from the others or below WCAG contrast.
const ADMIN = new URL('../../assets/admin/', import.meta.url);
const TOKENS = 'shared/ui/tokens.js';
const COLOUR = /#[0-9a-fA-F]{3,8}\b|\b(?:rgba?|hsla?)\(/;

test('admin colours come from the tokens', () => {
    const found = readdirSync(fileURLToPath(ADMIN), { recursive: true })
        .map((file) => file.split('\\').join('/'))
        .filter((file) => file.endsWith('.js') && file !== TOKENS && !file.includes('node_modules/'))
        .flatMap((file) => readFileSync(new URL(file, ADMIN), 'utf8')
            .split('\n')
            .filter((line) => COLOUR.test(line))
            .map((line) => `${file}: ${line.trim()}`));

    assert.deepEqual(found, [], 'Use a colour from shared/ui/tokens.js, or add one there.');
});
