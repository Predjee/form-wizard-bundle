import assert from 'node:assert/strict';
import { readdirSync, readFileSync } from 'node:fs';
import { test } from 'node:test';
import { fileURLToPath } from 'node:url';

// Sulu ships mobx-react 5: observer() turns a function component into a class and calls it as render, where hooks
// throw "Invalid hook call". A component with hooks is rendered by a hook-free observer shell instead.
const ADMIN = new URL('../../assets/admin/', import.meta.url);
const HOOK = /\buse(?:State|Effect|LayoutEffect|Ref|Callback|Memo|Reducer|Context)\s*\(/;

const hookComponents = (source) => {
    const names = [];
    for (const match of source.matchAll(/function\s+([A-Z]\w*)\s*\([^)]*\)\s*\{/g)) {
        let depth = 0;
        let end = match.index + match[0].length - 1;
        for (; end < source.length; end += 1) {
            depth += source[end] === '{' ? 1 : source[end] === '}' ? -1 : 0;
            if (depth === 0) {
                break;
            }
        }
        if (HOOK.test(source.slice(match.index, end))) {
            names.push(match[1]);
        }
    }

    return names;
};

test('no admin component with hooks is wrapped in observer()', () => {
    const offenders = readdirSync(fileURLToPath(ADMIN), { recursive: true })
        .map((file) => file.split('\\').join('/'))
        .filter((file) => file.endsWith('.js') && !file.includes('node_modules'))
        .flatMap((file) => {
            const source = readFileSync(new URL(file, ADMIN), 'utf8');

            return hookComponents(source)
                .filter((name) => new RegExp(`\\bobserver\\(\\s*${name}\\s*\\)`).test(source))
                .map((name) => `${file}: ${name}`);
        });

    assert.deepEqual(offenders, []);
});
