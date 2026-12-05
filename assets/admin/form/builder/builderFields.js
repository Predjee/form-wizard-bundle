// Field operations of the visual form builder (ADR 014). Plain functions without React or Sulu, so node tests
// cover them. A field that is moved keeps its object, so its uuid, name and unknown keys survive a save.

import { fieldsOf } from './builderState.js';
import { nameFromLabel } from './fieldNames.js';

const NAME_UNSAFE = /[^A-Za-z0-9_-]+/g;
const NAME_MAX_LENGTH = 64;
const NAME_SUFFIX_ROOM = 4;
const LOCKED_FIELD_KEYS = ['id', 'type'];

// The mails and the settings in each that can use a field: variables in subjects and texts, rules and the
// customer's address field.
const MAIL_TEXTS = {
  admin: ['subject', 'mailTextAdmin'],
  customer: ['customerSubject', 'mailTextCustomer'],
  payment_failed: ['failedMailSubject', 'failedMailText'],
  payment_reminder: ['reminderMailSubject', 'reminderMailText'],
  payment_refunded: ['refundedMailSubject', 'refundedMailText'],
};

/**
 * The settings of the Email tab that can use a field; the builder reads them to warn before a delete or move.
 */
export const MAIL_SETTING_KEYS = [...Object.values(MAIL_TEXTS).flat(), 'receivers', 'customerTextBlocks', 'customerEmailToField'];

export function fieldAt(steps, at) {
  return fieldsOf(steps?.[at?.step])[at?.field] ?? null;
}

/**
 * A name that no other field of the form uses: mail variables and prefill links address fields by name. `base`
 * is made safe for the server's name rules; a taken name gets `_2`, `_3`, ….
 */
export function uniqueFieldName(steps, base) {
  return uniqueName(new Set(steps.flatMap((step) => fieldsOf(step).map(nameOf))), base);
}

/**
 * `base` made safe for the server's name rules, with `_2`, `_3`, … added while it is in `taken`.
 */
export function uniqueName(taken, base) {
  const stem = (textOf(base).replace(NAME_UNSAFE, '_').replace(/^[-_]+|[-_]+$/g, '') || 'field')
    .slice(0, NAME_MAX_LENGTH - NAME_SUFFIX_ROOM);
  if (!taken.has(stem)) {
    return stem;
  }

  let number = 2;
  while (taken.has(`${stem}_${number}`)) {
    number++;
  }

  return `${stem}_${number}`;
}

/**
 * Adds a field of `type` below the selected field, or at the end of the selected step, and selects it.
 */
export function addField(state, type, label, newId) {
  const step = state.steps[state.selectedStep];
  if (!step || textOf(type) === '') {
    return state;
  }

  const fields = fieldsOf(step);
  const position = state.selectedField === null ? fields.length : state.selectedField + 1;
  const field = { id: newId, type, name: uniqueFieldName(state.steps, nameFromLabel(label) || type), label: textOf(label) };

  return {
    ...state,
    steps: replaceAt(state.steps, state.selectedStep, { ...step, fields: insertAt(fields, position, field) }),
    selectedField: position,
  };
}

/**
 * A field can go to its own step or to a step without a field of the same name, because the stored answers of a
 * step are keyed by field name.
 */
export function canMoveField(steps, from, toStep) {
  const field = fieldAt(steps, from);
  if (!field || !steps[toStep]) {
    return false;
  }

  return toStep === from.step || !fieldsOf(steps[toStep]).some((other) => nameOf(other) !== '' && nameOf(other) === nameOf(field));
}

/**
 * Moves a field to position `to.field` of step `to.step` (the end without `to.field`) and selects it. Rules in the
 * steps that use the field follow it to its new step.
 */
export function moveField(state, from, to) {
  if (!canMoveField(state.steps, from, to.step)) {
    return state;
  }

  const field = fieldAt(state.steps, from);
  const sameStep = from.step === to.step;
  const room = fieldsOf(state.steps[to.step]).length - (sameStep ? 1 : 0);
  const position = Number.isInteger(to.field) ? Math.min(Math.max(to.field, 0), room) : room;
  if (sameStep && position === from.field) {
    return state;
  }

  let steps = state.steps.map((step, index) => (index === from.step ? { ...step, fields: fieldsOf(step).filter((other, at) => at !== from.field) } : step));
  steps = steps.map((step, index) => (index === to.step ? { ...step, fields: insertAt(fieldsOf(step), position, field) } : step));
  if (!sameStep) {
    steps = retargetRules(steps, { step: state.steps[from.step]?.id, name: nameOf(field) }, state.steps[to.step]?.id);
  }

  return { ...state, steps, selectedStep: to.step, selectedField: position };
}

/**
 * Copies a field of the selected step below it with a new uuid and a unique name; its rules are copied too. The
 * prefill name is left out, because one link name fills one field.
 */
export function duplicateField(state, index, newId) {
  const step = state.steps[state.selectedStep];
  const field = fieldsOf(step)[index];
  if (!field) {
    return state;
  }

  const { prefillParam, ...copy } = structuredClone(field);
  copy.id = newId;
  copy.name = uniqueFieldName(state.steps, `${nameOf(field) || textOf(field.type)}_copy`);

  return {
    ...state,
    steps: replaceAt(state.steps, state.selectedStep, { ...step, fields: insertAt(fieldsOf(step), index + 1, copy) }),
    selectedField: index + 1,
  };
}

/**
 * Changes one setting of a field of the selected step. Every other key keeps its value and order; the uuid and
 * the type never change here, because stored answers depend on them.
 */
/**
 * Sets `key` of the field at `index` in the selected step. With `followLabel` a new label also renames a field
 * whose name was still the one made from its label.
 */
export function updateField(state, index, key, value, followLabel = false) {
  const step = state.steps[state.selectedStep];
  const field = fieldsOf(step)[index];
  if (!field || typeof key !== 'string' || key === '' || LOCKED_FIELD_KEYS.includes(key)) {
    return state;
  }

  const updated = { ...field, [key]: value };
  if (key === 'label' && followLabel) {
    const others = state.steps.map((current, at) => (at === state.selectedStep ? { ...current, fields: fieldsOf(current).filter((other) => other !== field) } : current));
    if (nameOf(field) === uniqueFieldName(others, nameFromLabel(field.label) || field.type)) {
      updated.name = uniqueFieldName(others, nameFromLabel(value) || field.type);
    }
  }

  return {
    ...state,
    steps: replaceAt(state.steps, state.selectedStep, { ...step, fields: replaceAt(fieldsOf(step), index, updated) }),
  };
}

export function removeField(state, index) {
  const step = state.steps[state.selectedStep];
  if (!fieldsOf(step)[index]) {
    return state;
  }

  return {
    ...state,
    steps: replaceAt(state.steps, state.selectedStep, { ...step, fields: fieldsOf(step).filter((field, at) => at !== index) }),
    selectedField: null,
  };
}

/**
 * What deleting a field affects: the parts of the form whose rules use it, the mails that use it (keys of
 * MAIL_TEXTS) and its prefill name.
 */
export function fieldDeleteImpact(steps, at, mail = null) {
  const field = fieldAt(steps, at);
  const reference = { step: steps[at.step]?.id, name: nameOf(field) };
  if (!field || !reference.step || reference.name === '') {
    return { dependents: [], mails: [], prefill: textOf(field?.prefillParam) };
  }

  const dependents = unique(Array.from(conditionOwners(steps))
    .filter((owner) => !(owner.step === at.step && owner.field === at.field) && uses(owner.conditions, reference))
    .map((owner) => owner.label));

  return { dependents, mails: mailsUsing(mail, reference), prefill: textOf(field.prefillParam) };
}

/**
 * What to warn about after a field moved to `at`: parts whose rules use the field but now come before it, fields
 * the field's own rules use that now come after it, and whether mail rules still point to its old step.
 */
export function moveWarnings(steps, at, mail = null, fromStepId = null) {
  const field = fieldAt(steps, at);
  const stepId = steps[at.step]?.id;
  const name = nameOf(field);
  if (!field || !stepId || name === '') {
    return { dependents: [], sources: [], mail: false };
  }

  const positions = fieldPositions(steps);
  const owners = Array.from(conditionOwners(steps));
  const before = (a, b) => a.step < b.step || (a.step === b.step && b.field !== null && a.field !== null && a.field < b.field);

  const dependents = owners
    .filter((owner) => !(owner.step === at.step && owner.field === at.field))
    .filter((owner) => uses(owner.conditions, { step: stepId, name }) && !before(at, owner))
    .map((owner) => owner.label);

  const sources = owners
    .filter((owner) => owner.step === at.step && owner.field === at.field)
    .flatMap((owner) => rulesOf(owner.conditions))
    .map((rule) => positions.get(referenceKey(rule?.field)))
    .filter((position) => position && !before(position, at))
    .map((position) => labelOf(fieldAt(steps, position)));

  const moved = fromStepId !== null && fromStepId !== stepId;

  return {
    dependents: unique(dependents),
    sources: unique(sources),
    mail: moved && mailRules(mail).some((conditions) => uses(conditions, { step: fromStepId, name })),
  };
}

function retargetRules(steps, reference, toStepId) {
  if (!reference.step || !toStepId || reference.name === '') {
    return steps;
  }

  const retarget = (conditions) => {
    if (!Array.isArray(conditions?.rules) || !uses(conditions, reference)) {
      return conditions;
    }

    return {
      ...conditions,
      rules: conditions.rules.map((rule) => (refersTo(rule, reference) ? { ...rule, field: { ...rule.field, step: toStepId } } : rule)),
    };
  };

  return mapList(steps, (step) => update(update(step, 'conditions', retarget(step?.conditions)), 'fields', mapList(step?.fields, (field) => mapField(field, retarget))));
}

function mapField(field, map) {
  const withConditions = update(field, 'conditions', map(field?.conditions));
  const withOptions = update(withConditions, 'options', mapList(field?.options, (option) => update(option, 'conditions', map(option?.conditions))));

  return update(withOptions, 'rowFields', mapList(field?.rowFields, (rowField) => mapField(rowField, map)));
}

// Every place that holds rules, with the position and label of the step or field it belongs to. Option and row
// rules belong to their field.
function* conditionOwners(steps) {
  for (const [stepIndex, step] of steps.entries()) {
    yield { conditions: step?.conditions, step: stepIndex, field: null, label: textOf(step?.title) || String(stepIndex + 1) };

    for (const [fieldIndex, field] of fieldsOf(step).entries()) {
      const owner = (conditions, label) => ({ conditions, step: stepIndex, field: fieldIndex, label });
      yield owner(field?.conditions, labelOf(field));
      for (const option of listOf(field?.options)) {
        yield owner(option?.conditions, labelOf(field));
      }
      for (const rowField of listOf(field?.rowFields)) {
        const label = labelOf(rowField) || labelOf(field);
        yield owner(rowField?.conditions, label);
        for (const option of listOf(rowField?.options)) {
          yield owner(option?.conditions, label);
        }
      }
    }
  }
}

function fieldPositions(steps) {
  const positions = new Map();
  steps.forEach((step, stepIndex) => fieldsOf(step).forEach((field, fieldIndex) => {
    if (step?.id && nameOf(field) !== '') {
      positions.set(referenceKey({ step: step.id, name: nameOf(field) }), { step: stepIndex, field: fieldIndex });
    }
  }));

  return positions;
}

function mailsUsing(mail, reference) {
  if (!mail || typeof mail !== 'object') {
    return [];
  }

  const usesVariable = (text) => typeof text === 'string' && variablePattern(reference.name).test(text);
  const used = Object.entries(MAIL_TEXTS)
    .filter(([, keys]) => keys.some((key) => usesVariable(mail[key])))
    .map(([kind]) => kind);

  if (listOf(mail.receivers).some((receiver) => uses(receiver?.conditions, reference))) {
    used.push('admin');
  }
  if (
    textOf(mail.customerEmailToField) === reference.name
    || listOf(mail.customerTextBlocks).some((block) => usesVariable(block?.text) || uses(block?.conditions, reference))
  ) {
    used.push('customer');
  }

  return Object.keys(MAIL_TEXTS).filter((kind) => used.includes(kind));
}

function mailRules(mail) {
  return [...listOf(mail?.receivers), ...listOf(mail?.customerTextBlocks)].map((item) => item?.conditions);
}

// Matches {{name}}, {{name.part}}, {{name|fallback}} and the {{#name}} … {{/name}} loop, as MailTemplateRenderer does.
function variablePattern(name) {
  const escaped = name.replace(/[.*+?^${}()|[\]\\-]/g, '\\$&');

  return new RegExp(`\\{\\{\\s*[#/]?\\s*${escaped}(?:\\.[A-Za-z0-9_-]+)?\\s*(?:\\|[^{}]*)?\\}\\}`);
}

function uses(conditions, reference) {
  return rulesOf(conditions).some((rule) => refersTo(rule, reference));
}

function refersTo(rule, reference) {
  return rule?.field?.step === reference.step && rule?.field?.name === reference.name;
}

function rulesOf(conditions) {
  return Array.isArray(conditions?.rules) ? conditions.rules : [];
}

function referenceKey(reference) {
  return `${reference?.step}::${reference?.name}`;
}

function update(object, key, value) {
  return !object || value === object[key] ? object : { ...object, [key]: value };
}

function mapList(list, map) {
  if (!Array.isArray(list)) {
    return list;
  }

  const mapped = list.map(map);

  return mapped.some((item, index) => item !== list[index]) ? mapped : list;
}

function replaceAt(list, index, item) {
  return list.map((current, position) => (position === index ? item : current));
}

function insertAt(list, index, item) {
  return [...list.slice(0, index), item, ...list.slice(index)];
}

function unique(values) {
  return [...new Set(values.filter(Boolean))];
}

function listOf(value) {
  return Array.isArray(value) ? value : [];
}

function labelOf(field) {
  return textOf(field?.label) || nameOf(field);
}

function nameOf(field) {
  return textOf(field?.name);
}

function textOf(value) {
  return typeof value === 'string' ? value.trim() : '';
}
