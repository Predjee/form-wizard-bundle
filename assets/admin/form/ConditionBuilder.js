import React from 'react';
import { observer } from 'mobx-react';
import { toJS } from 'mobx';
import { translate } from 'sulu-admin-bundle/utils';
import {
  Button, Icon, PillChoices, Popover, Select, color, ensureStylesheet, fontSize, radius, space,
} from '../shared/ui';
import { VALUE_INPUT, canNeverMatch, earlierSources, emptyRule, locate, optionsOf, ruleIssue, sourceKey } from './conditionSources';

const h = React.createElement;
const t = (key) => translate(`yiggle_hive.form.condition.${key}`);

const LABEL_LENGTH = 70;
// More values than fit as pills in a narrow panel go behind a button.
const PILL_LIMIT = 12;

const CONDITION_CSS = `
.hive-condition { display: flex; flex-direction: column; gap: ${space.m}px; }
.hive-condition__match { display: flex; flex-wrap: wrap; gap: ${space.s}px; align-items: center; }
.hive-condition__sentence { display: flex; flex-wrap: wrap; gap: ${space.s}px; align-items: center; padding: ${space.m}px 14px; border: 1px dashed ${color.lineStrong}; border-radius: ${radius.field}px; background: ${color.paper}; }
.hive-condition__sentence > .yh-select, .hive-condition__sentence > .yh-input { flex: 0 1 auto; max-width: 100%; }
.hive-condition__sentence > .yh-input { width: 14em; }
.hive-condition__values { flex: 1 1 100%; }
.hive-condition__values .yh-popover .yh-pills { max-height: 280px; overflow-y: auto; }
.hive-condition__remove { margin-left: auto; }
.hive-condition__joiner { align-self: center; padding: 0 10px; border: 1px solid ${color.line}; border-radius: ${radius.pill}px; background: ${color.paper}; color: ${color.muted}; font-size: 11px; font-weight: 700; line-height: 20px; letter-spacing: .04em; text-transform: uppercase; }
.hive-condition__issue { display: flex; flex: 1 1 100%; gap: 6px; align-items: flex-start; margin: 0; color: ${color.bad}; font-size: ${fontSize.small}px; }
.hive-condition__hint { margin: 0; color: ${color.muted}; font-size: ${fontSize.small}px; }
`;

const truncate = (label) => (label.length > LABEL_LENGTH ? `${label.slice(0, LABEL_LENGTH - 1)}…` : label);

const issueLine = (text, extra = {}) =>
  h('p', { className: 'hive-condition__issue', ...extra }, h(Icon, { name: 'alert', size: 16 }), h('span', null, text));

/**
 * A visibility rule as sentences of pill-shaped selects: "Show if [Distance] [is one of] [10 km] [15 km]". Only
 * earlier fields, the operators of their type and their own values are offered.
 */
class ConditionBuilder extends React.Component {
  get conditions() {
    const value = toJS(this.props.value);

    return value && Array.isArray(value.rules) ? value : null;
  }

  // Receivers are sent, not shown, so they get their own wording.
  label(key) {
    return this.props.schemaOptions?.scope?.value === 'receiver' ? t(`send_${key}`) : t(key);
  }

  get fieldTypes() {
    try {
      return JSON.parse(this.props.schemaOptions?.field_types?.value ?? '{}');
    } catch {
      return {};
    }
  }

  get groups() {
    return earlierSources(toJS(this.props.formInspector.getValueByPath('/steps')) ?? [], locate(this.props.dataPath), this.fieldTypes);
  }

  get labels() {
    return { yes: t('yes'), no: t('no') };
  }

  change(conditions) {
    this.props.onChange(conditions);
    this.props.onFinish();
  }

  changeRule(index, changes) {
    const conditions = this.conditions;
    conditions.rules[index] = { ...conditions.rules[index], ...changes };
    this.change(conditions);
  }

  handleMode = (onlyIf) => {
    this.change(onlyIf ? { match: 'all', rules: [emptyRule()] } : null);
  };

  handleMatch = (match) => {
    this.change({ ...this.conditions, match });
  };

  handleAddRule = () => {
    const conditions = this.conditions;
    conditions.rules.push(emptyRule());
    this.change(conditions);
  };

  handleRemoveRule(index) {
    const conditions = this.conditions;
    conditions.rules.splice(index, 1);
    this.change(conditions.rules.length > 0 ? conditions : null);
  }

  handleSource(index, key, sourcesByKey) {
    const source = sourcesByKey.get(key);
    const operators = this.fieldTypes[source?.type]?.operators ?? [];

    this.changeRule(index, { field: source ? source.reference : null, operator: operators[0] ?? null, value: null });
  }

  handleOperator(index, operator) {
    const rule = this.conditions.rules[index];
    const keepValue = VALUE_INPUT[operator] && VALUE_INPUT[operator] === VALUE_INPUT[rule.operator];

    this.changeRule(index, { operator, value: keepValue ? rule.value : null });
  }

  renderModeChoice(onlyIf, canUseRules = true) {
    return h(PillChoices, {
      name: `${this.props.dataPath}-mode`,
      legend: this.label('mode_legend'),
      hideLegend: true,
      value: onlyIf,
      disabled: !!this.props.disabled,
      choices: [
        { value: false, label: this.label('always') },
        { value: true, label: this.label('only_if'), disabled: !onlyIf && !canUseRules },
      ],
      onChange: this.handleMode,
    });
  }

  renderSourceSelect(index, rule, groups, sourcesByKey) {
    const selected = sourceKey(rule.field);

    return h(Select, {
      shape: 'pill',
      'aria-label': t('part_field'),
      placeholder: t('choose_field'),
      value: sourcesByKey.has(selected) ? selected : undefined,
      items: groups.map((group) => ({
        label: group.row ? t('this_row') : `${t('step')} ${group.stepIndex + 1}${group.title ? `: ${truncate(group.title)}` : ''}`,
        options: group.sources.map((source) => ({ value: source.key, label: truncate(source.label) })),
      })),
      onChange: (key) => this.handleSource(index, key, sourcesByKey),
    });
  }

  renderOperatorSelect(index, rule, source) {
    const operators = this.fieldTypes[source.type]?.operators ?? [];

    return h(Select, {
      shape: 'pill',
      'aria-label': t('part_operator'),
      placeholder: t('choose_operator'),
      value: rule.operator ?? undefined,
      items: operators.map((operator) => ({ value: operator, label: t(`operator.${operator}`) })),
      onChange: (operator) => this.handleOperator(index, operator),
    });
  }

  renderValueInput(index, rule, source) {
    const input = VALUE_INPUT[rule.operator];
    const valueKind = this.fieldTypes[source.type]?.values;
    const options = optionsOf(source, valueKind, this.labels, this.fieldTypes[source.type]?.choices);
    const onChange = (value) => this.changeRule(index, { value });

    if (options.length > 0 && input === 'multiple') {
      return this.renderValueChoices(index, rule, options, onChange);
    }

    if (options.length > 0) {
      return h(Select, {
        shape: 'pill',
        'aria-label': t('part_value'),
        placeholder: t('choose_value'),
        value: rule.value ?? undefined,
        items: options,
        onChange,
      });
    }

    const type = valueKind === 'number' ? 'number' : valueKind === 'date' ? 'date' : 'text';
    const toValue = (value) =>
      input === 'multiple' ? String(value ?? '').split(',').map((part) => part.trim()).filter(Boolean) : value ?? null;

    return h('input', {
      className: 'yh-input yh-input--pill',
      type,
      'aria-label': t('part_value'),
      placeholder: t('choose_value'),
      value: Array.isArray(rule.value) ? rule.value.join(', ') : rule.value ?? '',
      onChange: (event) => onChange(toValue(event.target.value)),
    });
  }

  renderValueChoices(index, rule, options, onChange) {
    const values = Array.isArray(rule.value) ? rule.value : [];
    const pills = h(PillChoices, {
      name: `${this.props.dataPath}-values-${index}`,
      legend: t('part_value'),
      hideLegend: true,
      multiple: true,
      value: values,
      choices: options,
      onChange,
    });
    if (options.length <= PILL_LIMIT) {
      return h('div', { className: 'hive-condition__values' }, pills);
    }

    const chosen = options.filter((option) => values.includes(option.value)).map((option) => option.label);

    return h('div', { className: 'hive-condition__values' },
      h(Popover, { label: chosen.length > 0 ? truncate(chosen.join(', ')) : t('choose_values'), title: t('choose_values'), icon: 'chevronDown' }, pills));
  }

  renderRule(rule, index, prefix, groups, sourcesByKey, issue) {
    const source = sourcesByKey.get(sourceKey(rule.field));

    return h('div', { key: index, className: 'hive-condition__sentence' },
      prefix ? h('span', null, prefix) : null,
      this.renderSourceSelect(index, rule, groups, sourcesByKey),
      source ? this.renderOperatorSelect(index, rule, source) : null,
      source && VALUE_INPUT[rule.operator] ? this.renderValueInput(index, rule, source) : null,
      h('span', { className: 'hive-condition__remove' },
        h(Button, { variant: 'ghost', small: true, iconOnly: true, icon: 'x', onClick: () => this.handleRemoveRule(index) }, t('remove_rule'))),
      issue ? issueLine(t(issue)) : null);
  }

  render() {
    ensureStylesheet('hive-condition-styles', CONDITION_CSS);
    const conditions = this.conditions;
    const groups = this.groups;
    if (!conditions) {
      // Nothing earlier to point at (e.g. the first field): offer the choice only once it can be used.
      return h('div', { className: 'hive-condition' },
        this.renderModeChoice(false, groups.length > 0),
        groups.length === 0 ? h('p', { className: 'hive-condition__hint' }, t('no_sources')) : null);
    }

    const sourcesByKey = new Map(groups.flatMap((group) => group.sources.map((source) => [source.key, source])));
    const issues = conditions.rules.map((rule) => ruleIssue(rule, sourcesByKey, this.fieldTypes, this.labels));
    const several = conditions.rules.length > 1;

    return h('div', { className: 'hive-condition' },
      this.renderModeChoice(true),
      groups.length === 0 ? h('p', { className: 'hive-condition__hint' }, t('no_sources')) : null,
      several
        ? h('div', { className: 'hive-condition__match' },
          h('span', null, this.label('match_prefix')),
          h(Select, {
            shape: 'pill',
            'aria-label': this.label('match_prefix'),
            value: conditions.match,
            items: [{ value: 'all', label: t('match_all') }, { value: 'any', label: t('match_any') }],
            onChange: this.handleMatch,
          }))
        : null,
      ...conditions.rules.flatMap((rule, index) => [
        index > 0
          ? h('span', { key: `joiner-${index}`, className: 'hive-condition__joiner', 'aria-hidden': true }, t(conditions.match === 'any' ? 'joiner_any' : 'joiner_all'))
          : null,
        this.renderRule(rule, index, several ? null : this.label('match_prefix'), groups, sourcesByKey, issues[index]),
      ]),
      canNeverMatch(conditions, issues) ? issueLine(this.label('never_visible'), { role: 'alert' }) : null,
      h('div', null, h(Button, { variant: 'ghost', small: true, icon: 'plus', onClick: this.handleAddRule }, t('add_rule'))));
  }
}

export default observer(ConditionBuilder);
