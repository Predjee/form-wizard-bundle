// Variables an editor can insert into mail subjects and texts; rendered by MailTemplateRenderer.

const ALL_GENERAL_VARIABLES = ['reference', 'date', 'total', 'payment_status', 'form'];
const COMMERCE_VARIABLES = ['total', 'payment_status'];
let commerceEnabled = true;

// Set from the admin config (yiggle_form_wizard.commerceEnabled); price variables are hidden without commerce.
export const setCommerceEnabled = (enabled) => {
  commerceEnabled = enabled !== false;
};

export const generalVariables = () => ALL_GENERAL_VARIABLES.filter((name) => commerceEnabled || !COMMERCE_VARIABLES.includes(name));

const DISPLAY_ONLY_TYPES = ['content_block'];

export const token = (name) => `{{${name}}}`;

const REPEATABLE_GROUP = 'wizard_repeatable_group';

const named = (field) => field && typeof field.name === 'string' && field.name.trim() !== '' && !DISPLAY_ONLY_TYPES.includes(field.type);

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

      return field.type === REPEATABLE_GROUP && labels.group
        ? groupVariables(field, prefix, labels, blocks)
        : [{ token: token(field.name), label: `${prefix} · ${field.label || field.name}` }];
    }),
  );

  // The same field name in two steps is one variable; a row field may share its name with a form field
  // (inside a repeat block the row wins), so those stay separate entries.
  const unique = fields.filter((variable, index) => fields.findIndex((other) => other.token === variable.token && (other.inBlock ?? false) === (variable.inBlock ?? false)) === index);

  return [...generalVariables().map((name) => ({ token: token(name), label: labels.general[name] })), ...unique];
}

export function insertAt(value, insertion, start, end) {
  const text = value ?? '';
  const from = Number.isInteger(start) ? start : text.length;
  const to = Number.isInteger(end) ? end : from;

  return { value: text.slice(0, from) + insertion + text.slice(to), cursor: from + insertion.length };
}

// Simple variables ({{name}}, {{name.count}}, {{name|fallback}}); repeat block markers ({{#…}}, {{/…}}) stay text.
const SIMPLE_TOKEN = /\{\{\s*([A-Za-z0-9_.-]+(?:\|[^{}<>]*)?)\s*\}\}/g;
const CHIP = /<span data-fw-variable="[^"]*">[^<]*<\/span>/g;

// Stored texts from before the chips hold bare tokens; wrap them so the editor shows them as chips.
export function wrapTokens(html) {
  const value = String(html ?? '');
  const chips = [];
  const masked = value.replace(CHIP, (chip) => `\u0000${chips.push(chip) - 1}\u0000`);
  const wrapped = masked.replace(SIMPLE_TOKEN, (match, inner) => `<span data-fw-variable="${escapeAttribute(inner.trim())}">${match}</span>`);

  return wrapped.replace(/\u0000(\d+)\u0000/g, (match, index) => chips[Number(index)]);
}

// Label per variable name for the chips: the picker label without its step prefix.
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
