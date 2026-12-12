import React, { useEffect, useMemo, useState } from 'react';
import { Loader } from 'sulu-admin-bundle/components';
import { translate } from 'sulu-admin-bundle/utils';
import { VALUE_INPUT } from '../form/conditionSources';
import { Button, Dialog, PillChoices, Select, SentenceRow, color, fontSize, radius, space } from '../shared/ui';

const h = React.createElement;
const t = (key) => translate(`yiggle_hive.submission.export.${key}`);
const tc = (key) => translate(`yiggle_hive.form.condition.${key}`);

const ID = 'hive-export';

const styles = {
  body: { display: 'grid', gap: space.l, color: color.ink, fontSize: fontSize.body },
  pair: { display: 'grid', gridTemplateColumns: 'repeat(auto-fit, minmax(220px, 1fr))', gap: space.m },
  hint: { color: color.muted, fontSize: fontSize.small, margin: `${space.xs}px 0 0` },
  error: { color: color.bad, fontSize: fontSize.small, margin: `${space.xs}px 0 0` },
  group: { margin: 0, padding: 0, border: 0, minWidth: 0 },
  rules: { display: 'grid', gap: space.s, margin: `${space.s}px 0`, padding: 0, listStyle: 'none' },
  rule: { padding: `${space.s}px ${space.m}px`, borderRadius: radius.field, background: color.canvas },
  remove: { marginLeft: 'auto' },
  value: { minWidth: 160 },
};

// Long labels (e.g. a full question) would stretch the dropdown beyond the screen.
const short = (label) => (label.length > 70 ? `${label.slice(0, 69)}…` : label);

const emptyFilter = () => ({ key: null, operator: null, value: null });

function TextField({ id, label, type, value, invalid = false, error = null, onChange }) {
  return h('div', null,
    h('label', { className: 'yh-label', htmlFor: id }, label),
    h('input', {
      id,
      type,
      className: 'yh-input',
      value,
      'aria-invalid': invalid ? 'true' : undefined,
      'aria-describedby': error ? `${id}-error` : undefined,
      onChange: (event) => onChange(event.target.value),
    }),
    error ? h('p', { id: `${id}-error`, style: styles.error }, error) : null);
}

// Same value kinds as the rule builder: options and yes/no become a choice, the rest a text, number or date input.
function ValueInput({ id, field, filter, onChange }) {
  const input = VALUE_INPUT[filter.operator];
  if (!field || !input) {
    return null;
  }

  const options = field.options.map((option) => ({
    value: option.value,
    label: short(option.label || (field.values === 'yes_no' ? tc(option.value === '1' ? 'yes' : 'no') : option.value)),
  }));

  if (options.length > 0 && input === 'multiple') {
    return h(PillChoices, {
      name: id,
      legend: tc('part_value'),
      hideLegend: true,
      multiple: true,
      value: Array.isArray(filter.value) ? filter.value : [],
      choices: options,
      onChange,
    });
  }
  if (options.length > 0) {
    return h(Select, { shape: 'pill', 'aria-label': tc('part_value'), placeholder: tc('choose_value'), value: filter.value, items: options, onChange });
  }

  const type = field.values === 'number' ? 'number' : field.values === 'date' ? 'date' : 'text';
  const toValue = (value) =>
    input === 'multiple' ? String(value ?? '').split(',').map((part) => part.trim()).filter(Boolean) : value;

  return h('input', {
    type,
    className: 'yh-input yh-input--pill',
    style: styles.value,
    'aria-label': tc('part_value'),
    placeholder: tc(input === 'multiple' ? 'choose_values' : 'choose_value'),
    value: Array.isArray(filter.value) ? filter.value.join(', ') : filter.value ?? '',
    onChange: (event) => onChange(toValue(event.target.value)),
  });
}

const isComplete = (filter) => {
  if (!filter.key || !filter.operator) {
    return false;
  }
  const input = VALUE_INPUT[filter.operator];

  return !input || (Array.isArray(filter.value) ? filter.value.length > 0 : filter.value !== null && filter.value !== '');
};

export default function ExportDialog({ formId, open, loading, onCancel, onConfirm }) {
  const [options, setOptions] = useState(null);
  const [error, setError] = useState(null);
  const [format, setFormat] = useState('xlsx');
  const [from, setFrom] = useState('');
  const [to, setTo] = useState('');
  const [statuses, setStatuses] = useState([]);
  const [minTotal, setMinTotal] = useState('');
  const [maxTotal, setMaxTotal] = useState('');
  const [filters, setFilters] = useState([]);

  useEffect(() => {
    if (!open || options) {
      return;
    }
    fetch(`/admin/api/hive/forms/${formId}/export-options`, { credentials: 'same-origin', headers: { Accept: 'application/json' } })
      .then((response) => (response.ok ? response.json() : Promise.reject(new Error(`HTTP ${response.status}`))))
      .then((data) => {
        setOptions(data);
        setFormat(data.formats[0]);
        setStatuses(data.defaultStatuses);
      })
      .catch((e) => setError(`${t('options_error')} (${e.message})`));
  }, [open, options, formId]);

  const fieldsByKey = useMemo(() => new Map((options?.fields ?? []).map((field) => [field.key, field])), [options]);
  const steps = useMemo(() => {
    const groups = [];
    (options?.fields ?? []).forEach((field) => {
      const last = groups[groups.length - 1];
      if (last && last.step === field.step) {
        last.fields.push(field);
      } else {
        groups.push({ step: field.step, title: field.stepTitle, fields: [field] });
      }
    });

    return groups;
  }, [options]);

  const changeFilter = (index, changes) => setFilters(filters.map((filter, i) => (i === index ? { ...filter, ...changes } : filter)));
  const handleField = (index, key) => {
    const field = fieldsByKey.get(key);
    changeFilter(index, { key, operator: field?.operators[0] ?? null, value: null });
  };
  const handleOperator = (index, operator) => {
    const filter = filters[index];
    const keepValue = VALUE_INPUT[operator] && VALUE_INPUT[operator] === VALUE_INPUT[filter.operator];
    changeFilter(index, { operator, value: keepValue ? filter.value : null });
  };

  const complete = filters.every(isComplete);
  // ISO dates compare as text; an end before the start would export nothing.
  const periodValid = from === '' || to === '' || from <= to;

  const handleConfirm = () => {
    const query = new URLSearchParams();
    statuses.forEach((status) => query.append('statuses[]', status));
    if (statuses.length === 0) {
      query.append('statuses', '');
    }
    [['from', from], ['to', to], ['minTotal', minTotal], ['maxTotal', maxTotal]].forEach(([name, value]) => {
      if (value !== '' && value !== null && value !== undefined) {
        query.append(name, value);
      }
    });
    if (filters.length > 0) {
      query.append('filters', JSON.stringify(filters.map(({ key, operator, value }) => ({ key, operator, value: VALUE_INPUT[operator] ? value : null }))));
    }
    onConfirm(format, query.toString());
  };

  const fieldItems = steps.map((step, stepIndex) => ({
    label: `${tc('step')} ${stepIndex + 1}${step.title ? `: ${step.title}` : ''}`,
    options: step.fields.map((option) => ({ value: option.key, label: short(option.label) })),
  }));

  const renderFilter = (filter, index) => {
    const field = fieldsByKey.get(filter.key);

    return h('li', { key: index, style: styles.rule },
      h(SentenceRow, null,
        h(Select, { shape: 'pill', 'aria-label': tc('part_field'), placeholder: tc('choose_field'), value: filter.key, items: fieldItems, onChange: (key) => handleField(index, key) }),
        h(Select, {
          shape: 'pill',
          'aria-label': tc('part_operator'),
          placeholder: tc('choose_operator'),
          disabled: !field,
          value: filter.operator,
          items: (field?.operators ?? []).map((operator) => ({ value: operator, label: tc(`operator.${operator}`) })),
          onChange: (operator) => handleOperator(index, operator),
        }),
        h(ValueInput, { id: `${ID}-filter-${index}`, field, filter, onChange: (value) => changeFilter(index, { value }) }),
        h('span', { style: styles.remove },
          h(Button, { variant: 'ghost', small: true, iconOnly: true, icon: 'trash', onClick: () => setFilters(filters.filter((_, i) => i !== index)) }, tc('remove_rule')))));
  };

  const body = !options
    ? (error ? h('p', { role: 'alert', style: styles.error }, error) : h(Loader))
    : h('div', { style: styles.body },
      h(PillChoices, {
        name: `${ID}-format`,
        legend: t('format'),
        value: format,
        choices: options.formats.map((value) => ({ value, label: t(`format_${value}`) })),
        onChange: setFormat,
      }),
      h('div', null,
        h(PillChoices, {
          name: `${ID}-status`,
          legend: t('status'),
          multiple: true,
          value: statuses,
          choices: options.statuses.map((status) => ({ value: status.value, label: status.label })),
          onChange: setStatuses,
        }),
        statuses.length === 0 ? h('p', { style: styles.hint }, t('all_statuses')) : null),
      h('div', { style: styles.pair },
        h(TextField, { id: `${ID}-from`, label: t('from'), type: 'date', value: from, onChange: setFrom }),
        h(TextField, { id: `${ID}-to`, label: t('to'), type: 'date', value: to, invalid: !periodValid, error: periodValid ? null : t('period_invalid'), onChange: setTo })),
      options.hasPayment
        ? h('div', { style: styles.pair },
          h(TextField, { id: `${ID}-min`, label: t('min_total'), type: 'number', value: minTotal, onChange: setMinTotal }),
          h(TextField, { id: `${ID}-max`, label: t('max_total'), type: 'number', value: maxTotal, onChange: setMaxTotal }))
        : null,
      h('fieldset', { style: styles.group, 'aria-describedby': `${ID}-answers-hint` },
        h('legend', { className: 'yh-label' }, t('answers')),
        h('p', { id: `${ID}-answers-hint`, style: { ...styles.hint, marginTop: 0 } }, t('answers_hint')),
        filters.length > 0 ? h('ul', { style: styles.rules }, filters.map(renderFilter)) : null,
        h(Button, { variant: 'ghost', small: true, icon: 'plus', onClick: () => setFilters([...filters, emptyFilter()]) }, t('add_filter'))));

  return h(
    Dialog,
    {
      cancelText: translate('sulu_admin.cancel'),
      confirmDisabled: !options || !complete || !periodValid,
      confirmLoading: loading,
      confirmText: t('download'),
      onCancel,
      onConfirm: handleConfirm,
      open,
      size: 'large',
      title: t('dialog_title'),
      describedByContent: false,
    },
    body,
  );
}
