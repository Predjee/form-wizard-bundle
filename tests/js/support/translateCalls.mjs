// Finds what the admin JavaScript asks `translate()` for: direct calls, and calls of a helper that puts a prefix in
// front of its key (`const t = (key) => translate(\`yiggle_hive.form.builder.${key}\`)`), also one imported from
// another file.
import { readdirSync, readFileSync } from 'node:fs';
import { dirname, join, relative, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';

export const ROOT = resolve(dirname(fileURLToPath(import.meta.url)), '../../..');
const ADMIN = join(ROOT, 'assets/admin');
const HELPER = /(?:export\s+)?const\s+(\w+)\s*=\s*\((\w+)[^)]*\)\s*=>\s*translate\(`([\w.]*)\$\{\2\}`/g;
const IMPORT = /import\s*\{([^}]*)\}\s*from\s*'(\.[^']+)'/g;

export function adminFiles(dir = ADMIN) {
  return readdirSync(dir, { withFileTypes: true }).flatMap((entry) => {
    const path = join(dir, entry.name);
    if (entry.isDirectory()) {
      return entry.name === 'node_modules' ? [] : adminFiles(path);
    }

    return entry.name.endsWith('.js') ? [path] : [];
  });
}

/**
 * Every call: `{ file, argument, keys }`, with `keys` the full keys when the argument is written out (a string, or a
 * condition choosing between strings) and `null` when the key is built from a value.
 */
export function translateCalls() {
  const sources = new Map(adminFiles().map((file) => [file, readFileSync(file, 'utf8')]));
  const exported = new Map();
  for (const [file, source] of sources) {
    for (const [, name, , prefix] of source.matchAll(HELPER)) {
      exported.set(`${file}#${name}`, prefix);
    }
  }

  const calls = [];
  for (const [file, source] of sources) {
    const helpers = new Map([['translate', '']]);
    for (const [, name, , prefix] of source.matchAll(HELPER)) {
      helpers.set(name, prefix);
    }
    for (const [, names, from] of source.matchAll(IMPORT)) {
      const target = resolve(dirname(file), from.endsWith('.js') ? from : `${from}.js`);
      for (const name of names.split(',').map((part) => part.trim().split(/\s+as\s+/))) {
        const prefix = exported.get(`${target}#${name[0]}`);
        if (prefix !== undefined) {
          helpers.set(name[1] ?? name[0], prefix);
        }
      }
    }

    const definitions = new Set([...source.matchAll(HELPER)].map((match) => match.index + match[0].lastIndexOf('translate(')));
    for (const [name, prefix] of helpers) {
      const call = new RegExp(`(?<![\\w.$])${name}\\(`, 'g');
      for (const match of source.matchAll(call)) {
        const start = match.index + match[0].length;
        if (definitions.has(match.index) || isDefinition(source, match.index)) {
          continue;
        }
        const argument = firstArgument(source, start);
        if (argument === '' || (name === 'translate' && !/^['"`]yiggle_hive\./.test(argument))) {
          continue;
        }
        calls.push({ file: relative(ROOT, file), argument, keys: writtenKeys(argument, prefix) });
      }
    }
  }

  return calls;
}

function isDefinition(source, index) {
  return /(?:const|function)\s+$/.test(source.slice(Math.max(0, index - 20), index));
}

function writtenKeys(argument, prefix) {
  const literal = /^(['"`])([\w.]+)\1$/.exec(argument);
  if (literal) {
    return [prefix + literal[2]];
  }
  const choice = /\?\s*(['"`])([\w.]+)\1\s*:\s*(['"`])([\w.]+)\3$/.exec(argument);

  return choice ? [prefix + choice[2], prefix + choice[4]] : null;
}

function firstArgument(source, start) {
  let depth = 0;
  let quote = null;
  for (let i = start; i < source.length; i += 1) {
    const char = source[i];
    if (quote !== null) {
      if (char === '\\') {
        i += 1;
      } else if (char === quote) {
        quote = null;
      }
      continue;
    }
    if (char === "'" || char === '"' || char === '`') {
      quote = char;
    } else if ('([{'.includes(char)) {
      depth += 1;
    } else if (')]}'.includes(char)) {
      if (depth === 0) {
        return source.slice(start, i).trim();
      }
      depth -= 1;
    } else if (char === ',' && depth === 0) {
      return source.slice(start, i).trim();
    }
  }

  return '';
}
