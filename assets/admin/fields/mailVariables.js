// Variables an editor can insert into mail subjects and texts; rendered by MailTemplateRenderer.

export const GENERAL_VARIABLES = ['reference', 'date', 'total', 'payment_status', 'form'];

const DISPLAY_ONLY_TYPES = ['content_block'];

export const token = (name) => `{{${name}}}`;

export function mailVariables(steps, labels) {
  const fields = (Array.isArray(steps) ? steps : []).flatMap((step, index) =>
    (Array.isArray(step?.fields) ? step.fields : [])
      .filter((field) => field && typeof field.name === 'string' && field.name.trim() !== '' && !DISPLAY_ONLY_TYPES.includes(field.type))
      .map((field) => ({
        token: token(field.name),
        label: `${labels.step} ${index + 1} · ${field.label || field.name}`,
      })),
  );

  const unique = fields.filter((variable, index) => fields.findIndex((other) => other.token === variable.token) === index);

  return [...GENERAL_VARIABLES.map((name) => ({ token: token(name), label: labels.general[name] })), ...unique];
}

export function insertAt(value, insertion, start, end) {
  const text = value ?? '';
  const from = Number.isInteger(start) ? start : text.length;
  const to = Number.isInteger(end) ? end : from;

  return { value: text.slice(0, from) + insertion + text.slice(to), cursor: from + insertion.length };
}
