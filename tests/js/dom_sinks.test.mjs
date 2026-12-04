import assert from 'node:assert/strict';
import { readdirSync, readFileSync } from 'node:fs';
import { test } from 'node:test';
import { fileURLToPath } from 'node:url';

// ADR 006 enforcement (FW-982): HTML from strings and code from strings are XSS sinks.
const ASSETS = new URL('../../assets/', import.meta.url);
const SOURCE = /\.(?:m?js|jsx|ts|tsx)$/;
const SINKS = /\.(?:innerHTML|outerHTML)\b|\.insertAdjacentHTML\s*\(|\bdocument\.write(?:ln)?\s*\(|(?<![\w.])eval\s*\(|\bnew\s+Function\s*\(/;
const REACT_SINK = /\bdangerouslySetInnerHTML\b/;

// File => trimmed lines, each reviewed: say why the HTML cannot carry visitor input.
const ALLOWLIST = {
    // The row prototype is rendered and escaped by the server-side form theme; only __name__ is replaced.
    'controllers/submission/repeatable_controller.js': [
        'const html = this.prototypeTarget.innerHTML.replaceAll("__name__", String(index))',
        'this.containerTarget.insertAdjacentHTML("beforeend", html)',
    ],
};

const sinkLines = (source, isAdmin) =>
    source
        .split('\n')
        .map((line) => line.trim())
        .filter((line) => !line.startsWith('//') && !line.startsWith('*'))
        .filter((line) => SINKS.test(line) || (isAdmin && REACT_SINK.test(line)));

const sources = () =>
    readdirSync(fileURLToPath(ASSETS), { recursive: true })
        .map((file) => file.split('\\').join('/'))
        .filter((file) => SOURCE.test(file) && !file.includes('node_modules/'));

test('every HTML or code sink in assets/ is allowlisted', () => {
    const found = {};
    for (const file of sources().sort()) {
        const lines = sinkLines(readFileSync(new URL(file, ASSETS), 'utf8'), file.startsWith('admin/'));
        if (lines.length > 0) {
            found[file] = lines;
        }
    }

    assert.deepEqual(found, ALLOWLIST, 'Build DOM nodes with textContent, or review the new sink and allowlist it.');
});

test('the scanner detects every sink', () => {
    for (const line of [
        'element.innerHTML = value',
        'element.outerHTML = value',
        'element.insertAdjacentHTML("beforeend", value)',
        'document.write(value)',
        'eval(value)',
        'const run = new Function("return 1")',
    ]) {
        assert.deepEqual(sinkLines(line, false), [line], line);
    }

    assert.deepEqual(sinkLines('<div dangerouslySetInnerHTML={{ __html: value }} />', true).length, 1);
    assert.deepEqual(sinkLines('<div dangerouslySetInnerHTML={{ __html: value }} />', false), []);
    assert.deepEqual(sinkLines('element.textContent = value; retrieval(value); this.evaluate(rule)', false), []);
});
