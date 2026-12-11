import React from 'react';
import { translate } from 'sulu-admin-bundle/utils';
import { Button, Icon, Popover } from '../../shared/ui';
import {
  NO_FILTERS, isFiltering, toggleAnswer, withHandled, withPeriod, withWhen,
} from './inboxFilterState';

const h = React.createElement;
const t = (key, parameters) => translate(`yiggle_hive.submission.inbox.filter.${key}`, parameters);

/**
 * Checkable pills on native inputs, so arrow keys, space and screen readers work as with any radio group or checkbox
 * list; a tick marks the chosen ones besides the colour.
 */
function Pills({ legend, type, name, options, isChecked, onToggle }) {
  return h('fieldset', { className: 'hive-filter__group' },
    h('legend', { className: 'hive-filter__legend' }, legend),
    h('div', { className: 'hive-pills' },
      options.map((option) => {
        const checked = isChecked(option.value);

        return h('label', { key: option.value, className: 'hive-pill' },
          h('input', {
            type,
            name,
            value: option.value,
            checked,
            className: 'hive-pill__input',
            onChange: () => onToggle(option.value),
          }),
          checked ? h(Icon, { name: 'check', size: 14 }) : null,
          h('span', null, option.label));
      })));
}

function DateField({ id, label, value, min, max, onChange }) {
  return h('label', { htmlFor: id, className: 'hive-filter__date' },
    h('span', null, label),
    h('input', { id, type: 'date', value, min, max, className: 'hive-filter__input', onChange: (event) => onChange(event.target.value) }));
}

/**
 * The *Filter* button of the inbox and its panel: when, handled and the options of each choice question. A pill
 * applies at once; typed dates apply once the editor pauses.
 *
 * @param {{filters: object, questions: Array<{key: string, label: string, options: Array<{value: string, label: string}>}>,
 *   followUp: boolean, activeCount: number, onChange: function(object), onChangeLater: function(object)}} props
 */
export default function FilterPanel({ filters, questions, followUp, activeCount, onChange, onChangeLater }) {
  const label = activeCount > 0 ? t('button_count', { count: activeCount }) : t('button');

  return h(Popover, { label, icon: 'filter', title: t('title'), align: 'end', variant: activeCount > 0 ? 'primary' : 'secondary' }, ({ close }) => h('div', { className: 'hive-filter' },
    h(Pills, {
      legend: t('when'),
      type: 'radio',
      name: 'hive-filter-when',
      options: ['any', 'today', 'week', 'period'].map((value) => ({ value, label: t(`when_${value}`) })),
      isChecked: (value) => filters.when === value,
      onToggle: (value) => onChange(withWhen(filters, value)),
    }),
    filters.when === 'period'
      ? h('div', { className: 'hive-filter__period' },
        h(DateField, { id: 'hive-filter-from', label: t('from'), value: filters.from, max: filters.to || undefined, onChange: (from) => onChangeLater(withPeriod(filters, from, filters.to)) }),
        h(DateField, { id: 'hive-filter-to', label: t('to'), value: filters.to, min: filters.from || undefined, onChange: (to) => onChangeLater(withPeriod(filters, filters.from, to)) }))
      : null,
    followUp
      ? h(Pills, {
        legend: t('handled'),
        type: 'radio',
        name: 'hive-filter-handled',
        options: ['either', 'yes', 'no'].map((value) => ({ value, label: t(`handled_choice_${value}`) })),
        isChecked: (value) => filters.handled === value,
        onToggle: (value) => onChange(withHandled(filters, value)),
      })
      : null,
    questions.map((question) => h(Pills, {
      key: question.key,
      legend: question.label,
      type: 'checkbox',
      name: `hive-filter-${question.key}`,
      options: question.options,
      isChecked: (value) => (filters.answers[question.key] ?? []).includes(value),
      onToggle: (value) => onChange(toggleAnswer(filters, question.key, value)),
    })),
    h('div', { className: 'hive-filter__actions' },
      isFiltering(filters) ? h(Button, { variant: 'ghost', small: true, onClick: () => onChange(NO_FILTERS) }, t('clear')) : null,
      h(Button, { variant: 'primary', small: true, onClick: () => close() }, t('done')))));
}
