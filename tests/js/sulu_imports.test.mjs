import assert from 'node:assert/strict';
import { existsSync, readdirSync, readFileSync } from 'node:fs';
import { test } from 'node:test';
import { fileURLToPath } from 'node:url';

// Webpack only warns about a missing export, so a wrong Sulu import builds and then crashes the screen at render time.
const ADMIN = new URL('../../assets/admin/', import.meta.url);
const SULU = new URL('../../vendor/sulu/sulu/src/Sulu/Bundle/AdminBundle/Resources/js/', import.meta.url);
const PACKAGE = 'sulu-admin-bundle';
const IMPORT = /^import\s+(?!type\b)([\w$\s{},]+?)\s+from\s+'sulu-admin-bundle(?:\/([\w/]+))?'/gm;
const BROWSER_GLOBALS = ['Audio', 'Blob', 'Element', 'Event', 'File', 'Image', 'Node', 'Option', 'Range', 'Text'];

export function parseImports(source) {
    return [...source.matchAll(IMPORT)].map(([, clause, path = '']) => {
        const braces = clause.match(/\{([^}]*)\}/);
        const named = braces === null ? [] : braces[1].split(',').map((part) => part.trim()).filter(Boolean).map((part) => {
            const [imported, local = imported] = part.split(/\s+as\s+/);

            return { imported, local };
        });
        const defaultName = clause.replace(/\{[^}]*\}/, '').replace(',', '').trim();

        return { path, named, defaultName: defaultName === '' ? null : defaultName };
    });
}

export function parseExports(source) {
    const names = new Set();
    for (const [, list] of source.matchAll(/^export\s+\{([^}]*)\}/gm)) {
        for (const part of list.split(',').map((item) => item.trim()).filter(Boolean)) {
            names.add(part.split(/\s+as\s+/).pop());
        }
    }
    for (const [, name] of source.matchAll(/^export\s+(?:const|let|function|class)\s+([\w$]+)/gm)) {
        names.add(name);
    }
    if (/^export\s+default\b/m.test(source)) {
        names.add('default');
    }

    return names;
}

const adminImports = () =>
    readdirSync(fileURLToPath(ADMIN), { recursive: true })
        .map((file) => file.split('\\').join('/'))
        .filter((file) => file.endsWith('.js') && !file.includes('node_modules/'))
        .sort()
        .flatMap((file) => parseImports(readFileSync(new URL(file, ADMIN), 'utf8')).map((entry) => ({ file, ...entry })));

const suluModule = (path) => {
    const index = new URL(path === '' ? 'index.js' : `${path}/index.js`, SULU);

    return existsSync(index) ? index : new URL(`${path}.js`, SULU);
};

const withoutSulu = !existsSync(SULU) && 'vendor/sulu/sulu is not installed; run composer install';

test('every import from the Sulu admin exists there', { skip: withoutSulu }, () => {
    const missing = [];
    for (const { file, path, named, defaultName } of adminImports()) {
        const module = suluModule(path);
        if (!existsSync(module)) {
            missing.push(`${file}: ${PACKAGE}/${path}`);
            continue;
        }
        const exported = parseExports(readFileSync(module, 'utf8'));
        const wanted = [...named.map(({ imported }) => imported), ...(defaultName === null ? [] : ['default'])];
        missing.push(...wanted.filter((name) => !exported.has(name)).map((name) => `${file}: ${name} from ${PACKAGE}/${path}`));
    }

    assert.deepEqual(missing, [], 'Import the component from the Sulu module that exports it.');
});

test('no Sulu import hides a global', () => {
    const globals = new Set([...Object.getOwnPropertyNames(globalThis), ...BROWSER_GLOBALS]);
    const shadowing = adminImports().flatMap(({ file, named, defaultName }) =>
        [...named.map(({ local }) => local), ...(defaultName === null ? [] : [defaultName])]
            .filter((name) => globals.has(name))
            .map((name) => `${file}: ${name}`));

    assert.deepEqual(shadowing, [], 'Rename the import, e.g. `Number as NumberInput`.');
});

test('the parsers read the import and export forms in use', () => {
    assert.deepEqual(parseImports("import snackbarStore from 'sulu-admin-bundle/stores/snackbarStore';\n"
        + "import {\n  Checkbox,\n  Number as NumberInput,\n} from 'sulu-admin-bundle/components';\n"
        + "import type { Foo } from 'sulu-admin-bundle/types';\n"), [
        { path: 'stores/snackbarStore', named: [], defaultName: 'snackbarStore' },
        { path: 'components', named: [{ imported: 'Checkbox', local: 'Checkbox' }, { imported: 'Number', local: 'NumberInput' }], defaultName: null },
    ]);
    assert.deepEqual(
        [...parseExports('export default Router;\nexport {getViewKeyFromRoute, Route as Path};\nexport type {AttributeMap};\nexport const x = 1;\n')].sort(),
        ['Path', 'default', 'getViewKeyFromRoute', 'x'],
    );
});
