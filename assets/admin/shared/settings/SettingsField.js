import React from 'react';
import { fieldRegistry } from 'sulu-admin-bundle/containers';
import { translate } from 'sulu-admin-bundle/utils';
import ChoiceCards from '../ui/ChoiceCards';
import Note from '../ui/Note';
import Switch from '../ui/Switch';
import { isSwitch, switchValue, toSchemaOptions } from './documentModel';

const h = React.createElement;

const fieldId = (name) => `yh-field-${name.replace(/[^A-Za-z0-9_-]/g, '-')}`;

/** Sulu's own words for a client validation error, as its Field shows them. */
function clientErrorText(error) {
  if (!error || Array.isArray(error) || typeof error.keyword !== 'string' || error.keyword === 'const') {
    return null;
  }

  return translate(`sulu_admin.error_${error.keyword.toLowerCase()}`);
}

function choicesOf(field, suluEntry) {
  const values = suluEntry?.options?.values?.value ?? toSchemaOptions(field.options).values?.value ?? [];

  return Array.isArray(values) ? values.map((entry) => ({ value: entry.name, label: entry.title ?? String(entry.name) })) : [];
}

/**
 * One setting: our own switch, checkbox and choice cards, any other type through its Sulu field component with the
 * label, help and error around it, and below it a consequence note and a context's add-on. Read-only fields stay
 * visible and say nothing they cannot do.
 */
export default function SettingsField({ field, suluEntry, formStore, formInspector, router, disabled, dependent, error, serverError, note, Addon }) {
  const id = fieldId(field.name);
  const helpId = field.help ? `${id}-help` : undefined;
  const errorText = serverError ?? clientErrorText(error);
  const errorId = errorText ? `${id}-error` : undefined;
  const noteId = note ? `${id}-note` : undefined;
  const describedBy = [helpId, errorId, noteId].filter(Boolean).join(' ') || undefined;
  const value = formStore.data[field.name];
  const change = (next) => {
    formStore.change(field.name, next);
    formStore.finishField(`/${field.name}`);
  };
  const className = `yh-field${dependent ? ' yh-field--dependent' : ''}`;
  const style = { gridColumn: `span ${Math.min(12, Math.max(1, field.width || 12))}` };
  const errorLine = errorText ? h('p', { id: errorId, className: 'yh-error' }, errorText) : null;
  const after = [
    errorLine,
    note ? h(Note, { key: 'note', id: noteId, tone: note.tone }, translate(note.key, note.parameters)) : null,
    Addon ? h(Addon, { key: 'addon', formStore, router, value }) : null,
  ];

  if (isSwitch(field) || field.type === 'checkbox') {
    const labelId = `${id}-label`;
    const toggle = switchValue(field, value);
    const control = isSwitch(field)
      ? h(Switch, { id, checked: toggle.checked, disabled, labelId, describedBy, onChange: (checked) => change(toggle.valueOf(checked)) })
      : h('input', { id, type: 'checkbox', checked: !!value, disabled, 'aria-labelledby': labelId, 'aria-describedby': describedBy, onChange: (event) => change(event.target.checked) });

    return h('div', { className, style, 'data-field': field.name },
      h('div', { className: 'yh-switch-row' },
        control,
        h('span', { className: 'yh-switch-row__text', onClick: () => !disabled && change(toggle.valueOf(!toggle.checked)) },
          h('strong', { id: labelId }, field.label),
          field.help ? h('span', { id: helpId, className: 'yh-hint' }, field.help) : null)),
      ...after);
  }

  if (field.options?.display === 'cards') {
    return h('div', { className, style, 'data-field': field.name },
      h(ChoiceCards, { name: field.name, legend: field.label, value, choices: choicesOf(field, suluEntry), disabled, describedBy, onChange: change }),
      field.help ? h('span', { id: helpId, className: 'yh-hint' }, field.help) : null,
      ...after);
  }

  let FieldType;
  try {
    FieldType = fieldRegistry.get(field.type);
  } catch {
    return null;
  }

  return h('div', { className, style, 'data-field': field.name },
    field.label ? h('label', { className: 'yh-label', htmlFor: id }, field.label, field.required ? ' *' : null) : null,
    h('div', { id: `${id}-control`, 'aria-describedby': describedBy },
      h(FieldType, {
        data: formStore.data,
        dataPath: `/${field.name}`,
        defaultType: suluEntry?.defaultType ?? field.defaultType ?? undefined,
        disabled,
        error,
        fieldTypeOptions: fieldRegistry.getOptions(field.type),
        formInspector,
        label: field.label || field.name,
        onChange: (next, context) => !disabled && formStore.change(field.name, next, context),
        onFinish: () => formStore.finishField(`/${field.name}`),
        onFocus: () => {},
        onSuccess: undefined,
        router,
        schemaOptions: suluEntry?.options ?? toSchemaOptions(field.options),
        schemaPath: `/${field.name}`,
        showAllErrors: true,
        types: suluEntry?.types,
        value,
      })),
    field.help ? h('span', { id: helpId, className: 'yh-hint' }, field.help) : null,
    ...after);
}

export { fieldId };
