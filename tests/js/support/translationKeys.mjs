// The keys of the bundle's admin translations, read without a YAML library: the files are nested maps with one
// key per line, and a value may continue on the lines after its key.
import { readFileSync } from 'node:fs';

const KEY_LINE = /^( *)('(?:[^']|'')*'|"[^"]*"|[^\s'"#][^:]*?):(?:\s+(.*))?$/;

export const LOCALES = ['en', 'nl'];

export function translationKeys(domain, locale) {
  const url = new URL(`../../../translations/${domain}.${locale}.yaml`, import.meta.url);
  const keys = new Set();
  const path = [];
  let openQuote = null;

  for (const line of readFileSync(url, 'utf8').split('\n')) {
    if (openQuote !== null) {
      if (closesQuote(line, openQuote)) {
        openQuote = null;
      }
      continue;
    }
    const match = KEY_LINE.exec(line);
    if (!match || line.trim().startsWith('#')) {
      continue;
    }
    const depth = match[1].length / 2;
    const key = match[2].replace(/^'(.*)'$/, '$1').replace(/^"(.*)"$/, '$1').replace(/''/g, "'");
    const value = (match[3] ?? '').trim();
    path.length = depth;
    path[depth] = key;
    if (value === '') {
      continue;
    }
    keys.add(path.join('.'));
    const quote = value[0] === "'" || value[0] === '"' ? value[0] : null;
    if (quote !== null && !closesQuote(value.slice(1), quote)) {
      openQuote = quote;
    }
  }

  return keys;
}

function closesQuote(text, quote) {
  const rest = quote === "'" ? text.replace(/''/g, '') : text.replace(/\\"/g, '');

  return rest.includes(quote);
}
