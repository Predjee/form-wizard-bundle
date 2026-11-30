// Field names in the visual form builder (FW-909). A name keys stored answers, export columns, mail variables,
// prefill links and webhook payloads, so a saved name only changes when the editor explicitly asks for it.
// Plain functions without React or Sulu, so node tests cover them.

import { fieldsOf } from './builderState.js';

/**
 * `label` as a name: lower case, accents dropped, everything but letters and digits joined by `_`.
 */
export function nameFromLabel(label) {
  return (typeof label === 'string' ? label : '')
    .normalize('NFD')
    .replace(/[̀-ͯ]/g, '')
    .toLowerCase()
    .replace(/[^a-z0-9]+/g, '_')
    .replace(/^_+|_+$/g, '');
}

/**
 * The fields as they are stored: per field uuid the names of its row fields. Taken when the builder
 * opens a saved form and after every save.
 */
export function savedNames(steps) {
  const saved = new Map();
  (Array.isArray(steps) ? steps : []).forEach((step) => fieldsOf(step).forEach((field) => {
    if (typeof field?.id === 'string' && field.id !== '') {
      const rows = Array.isArray(field.rowFields) ? field.rowFields.map((row) => textOf(row?.name)) : [];
      saved.set(field.id, { rows: new Set(rows.filter(Boolean)) });
    }
  }));

  return saved;
}

/**
 * Whether the field is stored, or with `rowField` whether that row field of the group `field` is stored under its
 * current name; row fields have no uuid of their own.
 */
export function isSaved(saved, field, rowField = null) {
  const entry = saved?.get(field?.id);
  if (!entry) {
    return false;
  }

  return rowField === null || entry.rows.has(textOf(rowField?.name));
}

/**
 * A stored name is read-only while answers may use it: when the form has submissions, or while that is not known yet.
 */
export function isNameLocked(usage, saved, field, rowField = null) {
  return isSaved(saved, field, rowField) && (usage === null || usage.submissions > 0);
}

/**
 * The number of submissions with an answer for the field; a row field counts those of its group.
 */
export function submissionsOf(usage, fieldId) {
  return usage?.fields?.find((field) => field.id === fieldId)?.submissions ?? 0;
}

function textOf(value) {
  return typeof value === 'string' ? value.trim() : '';
}
