// Variables an editor can insert into mail subjects and texts; rendered by MailTemplateRenderer.

export const GENERAL_VARIABLES = ['reference', 'date', 'total', 'payment_status', 'form'];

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

  return [...GENERAL_VARIABLES.map((name) => ({ token: token(name), label: labels.general[name] })), ...unique];
}

export function insertAt(value, insertion, start, end) {
  const text = value ?? '';
  const from = Number.isInteger(start) ? start : text.length;
  const to = Number.isInteger(end) ? end : from;

  return { value: text.slice(0, from) + insertion + text.slice(to), cursor: from + insertion.length };
}
