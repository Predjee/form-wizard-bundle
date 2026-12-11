// Variables an editor can insert into mail subjects and texts; rendered by MailTemplateRenderer.

const CORE_GENERAL_VARIABLES = ['reference', 'date', 'form'];
let general = CORE_GENERAL_VARIABLES;

// Set from the admin config (yiggle_hive_notification.generalMailVariables): the core and its contributors.
export const setGeneralVariables = (names) => {
  general = Array.isArray(names) && names.every((name) => typeof name === 'string') ? [...names] : CORE_GENERAL_VARIABLES;
};

export const generalVariables = () => [...general];

let fieldTypes = {};

// Set from the admin config (yiggle_hive_notification.fieldTypes): per field type whether it takes answers and repeats
// row fields, so a type of a host package takes part like a bundle type.
export const setFieldTypes = (types) => {
  fieldTypes = types && typeof types === 'object' ? { ...types } : {};
};

export const fieldType = (type) => fieldTypes[type] ?? null;

const takesAnswers = (type) => fieldTypes[type]?.answers !== false;
const repeatsRows = (type) => fieldTypes[type]?.rows === true;

export const token = (name) => `{{${name}}}`;

const named = (field) => field && typeof field.name === 'string' && field.name.trim() !== '' && takesAnswers(field.type);

// {{#group}} … {{/group}} repeats its content once per row; inside it {{nr}} and the row fields are available.
export const loopBlock = (name, rowFields) => [
  `{{#${name}}}`,
  `{{nr}}. ${rowFields.map((field) => token(field.name)).join(' ')}`,
  `{{/${name}}}`,
].join('\n');

function groupVariables(field, prefix, labels, blocks) {
  const rowFields = (Array.isArray(field.rowFields) ? field.rowFields : []).filter(named);
  const group = `${prefix} · ${field.label || field.name}`;
  const variables = [];

  if (blocks && rowFields.length > 0) {
    variables.push({ token: loopBlock(field.name, rowFields), label: `${group} – ${labels.group.repeat}` });
  }
  variables.push(
    { token: token(field.name), label: `${group} – ${labels.group.list}` },
    { token: token(`${field.name}.count`), label: `${group} – ${labels.group.count}` },
    ...rowFields.map((rowField) => ({ token: token(`${field.name}.${rowField.name}`), label: `${group} › ${rowField.label || rowField.name} (${labels.group.all})` })),
  );
  if (blocks) {
    variables.push(...rowFields.map((rowField) => ({ token: token(rowField.name), inBlock: true, label: `${group} › ${rowField.label || rowField.name} (${labels.group.in_block})` })));
  }

  return variables;
}

// blocks: offer repeat blocks and row fields (texts); subjects are one line, so they only get the summaries.
export function mailVariables(steps, labels, blocks = false) {
  const fields = (Array.isArray(steps) ? steps : []).flatMap((step, index) =>
    (Array.isArray(step?.fields) ? step.fields : []).filter(named).flatMap((field) => {
      const prefix = `${labels.step} ${index + 1}`;

      return repeatsRows(field.type) && labels.group
        ? groupVariables(field, prefix, labels, blocks)
        : [{ token: token(field.name), label: `${prefix} · ${field.label || field.name}` }];
    }),
  );

  // The same field name in two steps is one variable; a row field may share its name with a form field
  // (inside a repeat block the row wins), so those stay separate entries.
  const unique = fields.filter((variable, index) => fields.findIndex((other) => other.token === variable.token && (other.inBlock ?? false) === (variable.inBlock ?? false)) === index);

  return [...generalVariables().map((name) => ({ token: token(name), label: labels.general[name] })), ...unique];
}

const STEP_SEPARATOR = ' · ';

// The picker's sections: general data first, then one per step, each label without its step.
export function groupedVariables(variables, generalTitle) {
  const groups = new Map();
  variables.forEach((variable) => {
    const at = variable.label.indexOf(STEP_SEPARATOR);
    const title = at === -1 ? generalTitle : variable.label.slice(0, at);
    const label = at === -1 ? variable.label : variable.label.slice(at + STEP_SEPARATOR.length);
    groups.set(title, [...(groups.get(title) ?? []), { ...variable, label }]);
  });

  return Array.from(groups, ([title, members]) => ({ title, variables: members }));
}

export function insertAt(value, insertion, start, end) {
  const text = value ?? '';
  const from = Number.isInteger(start) ? start : text.length;
  const to = Number.isInteger(end) ? end : from;

  return { value: text.slice(0, from) + insertion + text.slice(to), cursor: from + insertion.length };
}

// Simple variables ({{name}}, {{name.count}}, {{name|fallback}}); repeat block markers ({{#…}}, {{/…}}) stay text.
const SIMPLE_TOKEN = /\{\{\s*([A-Za-z0-9_.-]+(?:\|[^{}<>]*)?)\s*\}\}/g;
const CHIP = /<span data-hive-variable="[^"]*">[^<]*<\/span>/g;

// A stored text may hold bare tokens, saved without chips; wrap them so the editor shows them as chips.
export function wrapTokens(html) {
  const value = String(html ?? '');
  const chips = [];
  const masked = value.replace(CHIP, (chip) => `\u0000${chips.push(chip) - 1}\u0000`);
  const wrapped = masked.replace(SIMPLE_TOKEN, (match, inner) => `<span data-hive-variable="${escapeAttribute(inner.trim())}">${match}</span>`);

  return wrapped.replace(/\u0000(\d+)\u0000/g, (match, index) => chips[Number(index)]);
}

export function variableLabels(variables) {
  const labels = new Map();
  variables.forEach((variable) => {
    const match = /^\{\{([^#/][^{}]*)\}\}$/.exec(variable.token);
    if (match && !labels.has(match[1])) {
      labels.set(match[1], variable.label.replace(/^[^·]*·\s*/, ''));
    }
  });

  return labels;
}

const escapeAttribute = (value) => value.replace(/&/g, '&amp;').replace(/"/g, '&quot;').replace(/</g, '&lt;');
