import React, { useEffect, useMemo, useState } from 'react';
import { Button, Dialog, Form, Input, Loader, MultiSelect, SingleSelect } from 'sulu-admin-bundle/components';
import { translate } from 'sulu-admin-bundle/utils';
import { VALUE_INPUT } from '../form/conditionSources';
import { color, fontSize, space } from '../shared/ui/tokens';

const h = React.createElement;
const t = (key) => translate(`yiggle_hive.submission.export.${key}`);
const tc = (key) => translate(`yiggle_hive.form.condition.${key}`);

const styles = {
  rule: { display: 'flex', flexWrap: 'wrap', gap: 8, alignItems: 'center', marginBottom: 12 },
  ruleField: { flex: '1 1 calc(100% - 56px)', minWidth: 0 },
  ruleRemove: { flex: '0 0 auto' },
  rulePart: { flex: '1 1 200px', minWidth: 0 },
  hint: { color: color.muted, fontSize: fontSize.small, margin: `${space.xs}px 0 0` },
  error: { color: color.error, fontSize: fontSize.small, margin: `0 0 ${space.m}px` },
};

// Long labels (e.g. a full question) would stretch the dropdown beyond the screen.
const short = (label) => (label.length > 70 ? `${label.slice(0, 69)}…` : label);

const emptyFilter = () => ({ key: null, operator: null, value: null });

// Same value kinds as the rule builder: options and yes/no become a select, the rest a text, number or date input.
function ValueInput({ field, filter, onChange }) {
  const input = VALUE_INPUT[filter.operator];
  if (!field || !input) {
    return h('span');
  }

  const options = field.options.map((option) => ({
    ...option,
    label: option.label || (field.values === 'yes_no' ? tc(option.value === '1' ? 'yes' : 'no') : option.value),
  }));

  if (options.length > 0 && input === 'multiple') {
    return h(
      MultiSelect,
      { noneSelectedText: tc('choose_values'), onChange, values: Array.isArray(filter.value) ? filter.value : [] },
      options.map((option) => h(MultiSelect.Option, { key: option.value, value: option.value }, option.label)),
    );
  }
  if (options.length > 0) {
    return h(
      SingleSelect,
      { onChange, value: filter.value ?? undefined },
      options.map((option) => h(SingleSelect.Option, { key: option.value, value: option.value }, short(option.label))),
    );
  }

  const type = field.values === 'number' ? 'number' : field.values === 'date' ? 'date' : 'text';
  const toValue = (value) =>
    input === 'multiple' ? String(value ?? '').split(',').map((part) => part.trim()).filter(Boolean) : value ?? null;

  return h(Input, {
    onChange: (value) => onChange(toValue(value)),
    placeholder: tc('choose_value'),
    type,
    value: Array.isArray(filter.value) ? filter.value.join(', ') : filter.value ?? '',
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

  const renderFilter = (filter, index) => {
    const field = fieldsByKey.get(filter.key);

    return h(
      'div',
      { key: index, style: styles.rule },
      h(
        'div',
        { style: styles.ruleField },
        h(
          SingleSelect,
          { onChange: (key) => handleField(index, key), value: filter.key ?? undefined },
          steps.flatMap((step, stepIndex) => [
            h(SingleSelect.Option, { disabled: true, key: `step-${stepIndex}`, value: `step-${stepIndex}` }, `${tc('step')} ${stepIndex + 1}${step.title ? `: ${step.title}` : ''}`),
            ...step.fields.map((option) => h(SingleSelect.Option, { key: option.key, value: option.key }, `  ${short(option.label)}`)),
          ]),
        ),
      ),
      h('div', { style: styles.ruleRemove }, h(Button, { icon: 'su-trash-alt', onClick: () => setFilters(filters.filter((_, i) => i !== index)), skin: 'icon' })),
      h(
        'div',
        { style: styles.rulePart },
        h(
          SingleSelect,
          { disabled: !field, onChange: (operator) => handleOperator(index, operator), value: filter.operator ?? undefined },
          (field?.operators ?? []).map((operator) => h(SingleSelect.Option, { key: operator, value: operator }, tc(`operator.${operator}`))),
        ),
      ),
      h('div', { style: styles.rulePart }, h(ValueInput, { field, filter, onChange: (value) => changeFilter(index, { value }) })),
    );
  };

  const body = !options
    ? (error ? h('p', { style: styles.error }, error) : h(Loader))
    : h(
        Form,
        null,
        h(
          Form.Field,
          { colSpan: 6, label: t('format') },
          h(
            SingleSelect,
            { onChange: setFormat, value: format },
            options.formats.map((value) => h(SingleSelect.Option, { key: value, value }, t(`format_${value}`))),
          ),
        ),
        h(
          Form.Field,
          { colSpan: 6, label: t('status') },
          h(
            MultiSelect,
            { allSelectedText: t('all_statuses'), noneSelectedText: t('all_statuses'), onChange: setStatuses, values: statuses },
            options.statuses.map((status) => h(MultiSelect.Option, { key: status.value, value: status.value }, status.label)),
          ),
        ),
        h(Form.Field, { colSpan: 6, label: t('from') }, h(Input, { onChange: (value) => setFrom(value ?? ''), type: 'date', value: from })),
        h(Form.Field, { colSpan: 6, error: periodValid ? undefined : t('period_invalid'), label: t('to') }, h(Input, { onChange: (value) => setTo(value ?? ''), type: 'date', valid: periodValid, value: to })),
        options.hasPayment && h(Form.Field, { colSpan: 6, label: t('min_total') }, h(Input, { onChange: (value) => setMinTotal(value ?? ''), type: 'number', value: minTotal })),
        options.hasPayment && h(Form.Field, { colSpan: 6, label: t('max_total') }, h(Input, { onChange: (value) => setMaxTotal(value ?? ''), type: 'number', value: maxTotal })),
        h(
          Form.Field,
          { colSpan: 12, description: t('answers_hint'), label: t('answers') },
          h(
            'div',
            null,
            ...filters.map(renderFilter),
            h(Button, { icon: 'su-plus', onClick: () => setFilters([...filters, emptyFilter()]), skin: 'link' }, t('add_filter')),
          ),
        ),
      );

  return h(
    Dialog,
    {
      align: 'left',
      cancelText: translate('sulu_admin.cancel'),
      confirmDisabled: !options || !complete || !periodValid,
      confirmLoading: loading,
      confirmText: t('download'),
      onCancel,
      onConfirm: handleConfirm,
      open,
      size: 'large',
      title: t('dialog_title'),
    },
    body,
  );
}
