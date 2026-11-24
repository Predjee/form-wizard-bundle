import React from 'react';
import { observer } from 'mobx-react';
import { toJS } from 'mobx';
import { Button, Input, MultiSelect, SingleSelect } from 'sulu-admin-bundle/components';
import { translate } from 'sulu-admin-bundle/utils';
import { VALUE_INPUT, canNeverMatch, earlierSources, emptyRule, locate, optionsOf, ruleIssue, sourceKey } from './conditionSources';

const h = React.createElement;
const t = (key) => translate(`yiggle_form_wizard.admin.condition.${key}`);

// Sulu's admin palette: borders #e1e1e1, muted text #666, errors #cf3839, radius 3px, 8px spacing grid.
const styles = {
  choice: { display: 'flex', flexWrap: 'wrap', gap: '8px 24px', marginBottom: 16 },
  choiceLabel: { display: 'inline-flex', alignItems: 'center', gap: 8, cursor: 'pointer', lineHeight: '20px' },
  // The field picker gets its own row; operator and value share a row and wrap below each other
  // when a nested block is too narrow, so no select gets squeezed into a truncated label.
  card: { border: '1px solid #e1e1e1', borderRadius: 3, background: '#fafafa', padding: 12 },
  rule: { display: 'flex', flexWrap: 'wrap', gap: 8, alignItems: 'center' },
  ruleSource: { flex: '1 1 calc(100% - 48px)', minWidth: 0 },
  ruleRemove: { flex: '0 0 40px', display: 'flex', justifyContent: 'center' },
  rulePart: { flex: '1 1 180px', minWidth: 0 },
  joiner: { margin: '6px 0 6px 12px', fontSize: 12, fontWeight: 700, textTransform: 'uppercase', letterSpacing: '0.04em', color: '#666' },
  disabled: { color: '#999', cursor: 'not-allowed' },
  match: { display: 'flex', flexWrap: 'wrap', gap: 8, alignItems: 'center', marginBottom: 12 },
  matchSelect: { flex: '0 1 260px', minWidth: 180 },
  issue: { color: '#cf3839', fontSize: 12, margin: '8px 0 0' },
  hint: { color: '#666', fontSize: 12, margin: '0 0 12px' },
  footer: { marginTop: 12 },
};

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
    const name = `${this.props.dataPath}-mode`;
    const radio = (checked, mode, label, disabled = false) =>
      h(
        'label',
        { style: disabled ? { ...styles.choiceLabel, ...styles.disabled } : styles.choiceLabel },
        h('input', { checked, disabled, name, onChange: () => this.handleMode(mode), type: 'radio' }),
        label,
      );

    return h(
      'div',
      { style: styles.choice },
      radio(!onlyIf, false, this.label('always')),
      radio(onlyIf, true, this.label('only_if'), !onlyIf && !canUseRules),
    );
  }

  renderSourceSelect(index, rule, groups, sourcesByKey) {
    const selected = sourceKey(rule.field);

    return h(
      SingleSelect,
      { onChange: (key) => this.handleSource(index, key, sourcesByKey), value: sourcesByKey.has(selected) ? selected : undefined },
      groups.flatMap((group) => [
        h(
          SingleSelect.Option,
          { disabled: true, key: `group-${group.row ? 'row' : group.stepIndex}`, value: `group-${group.row ? 'row' : group.stepIndex}` },
          group.row ? t('this_row') : `${t('step')} ${group.stepIndex + 1}${group.title ? `: ${group.title}` : ''}`,
        ),
        ...group.sources.map((source) => h(SingleSelect.Option, { key: source.key, value: source.key }, `  ${source.label.length > 70 ? `${source.label.slice(0, 69)}…` : source.label}`)),
      ]),
    );
  }

  renderOperatorSelect(index, rule, source) {
    const operators = this.fieldTypes[source?.type]?.operators ?? [];

    return h(
      SingleSelect,
      { disabled: !source, onChange: (operator) => this.handleOperator(index, operator), value: rule.operator ?? undefined },
      operators.map((operator) => h(SingleSelect.Option, { key: operator, value: operator }, t(`operator.${operator}`))),
    );
  }

  renderValueInput(index, rule, source) {
    const input = VALUE_INPUT[rule.operator];
    if (!source || !input) {
      return h('span');
    }

    const valueKind = this.fieldTypes[source.type]?.values;
    const options = optionsOf(source, valueKind, this.labels);
    const onChange = (value) => this.changeRule(index, { value });

    if (options.length > 0 && input === 'multiple') {
      return h(
        MultiSelect,
        { noneSelectedText: t('choose_values'), onChange, values: Array.isArray(rule.value) ? rule.value : [] },
        options.map((option) => h(MultiSelect.Option, { key: option.value, value: option.value }, option.label)),
      );
    }

    if (options.length > 0) {
      return h(
        SingleSelect,
        { onChange, value: rule.value ?? undefined },
        options.map((option) => h(SingleSelect.Option, { key: option.value, value: option.value }, option.label)),
      );
    }

    const type = valueKind === 'number' ? 'number' : valueKind === 'date' ? 'date' : 'text';
    const toValue = (value) =>
      input === 'multiple' ? String(value ?? '').split(',').map((part) => part.trim()).filter(Boolean) : value ?? null;

    return h(Input, {
      onChange: (value) => onChange(toValue(value)),
      placeholder: t('choose_value'),
      type,
      value: Array.isArray(rule.value) ? rule.value.join(', ') : rule.value ?? '',
    });
  }

  renderRule(rule, index, groups, sourcesByKey, issue) {
    const source = sourcesByKey.get(sourceKey(rule.field));

    return h(
      'div',
      { key: index, style: styles.card },
      h(
        'div',
        { style: styles.rule },
        h('div', { style: styles.ruleSource }, this.renderSourceSelect(index, rule, groups, sourcesByKey)),
        h('div', { style: styles.ruleRemove, title: t('remove_rule') }, h(Button, { icon: 'su-trash-alt', onClick: () => this.handleRemoveRule(index), skin: 'icon' })),
        h('div', { style: styles.rulePart }, this.renderOperatorSelect(index, rule, source)),
        h('div', { style: styles.rulePart }, this.renderValueInput(index, rule, source)),
      ),
      issue && h('p', { style: styles.issue }, t(issue)),
    );
  }

  render() {
    const conditions = this.conditions;
    const groups = this.groups;
    if (!conditions) {
      // Nothing earlier to point at (e.g. the first field): offer the choice only once it can be used.
      return groups.length > 0
        ? this.renderModeChoice(false)
        : h('div', null, this.renderModeChoice(false, false), h('p', { style: styles.hint }, t('no_sources')));
    }

    const sourcesByKey = new Map(groups.flatMap((group) => group.sources.map((source) => [source.key, source])));
    const issues = conditions.rules.map((rule) => ruleIssue(rule, sourcesByKey, this.fieldTypes, this.labels));

    return h(
      'div',
      null,
      this.renderModeChoice(true),
      groups.length === 0 && h('p', { style: styles.hint }, t('no_sources')),
      conditions.rules.length > 1 &&
        h(
          'div',
          { style: styles.match },
          h('span', null, this.label('match_prefix')),
          h(
            'div',
            { style: styles.matchSelect },
            h(
              SingleSelect,
              { onChange: this.handleMatch, value: conditions.match },
              h(SingleSelect.Option, { value: 'all' }, t('match_all')),
              h(SingleSelect.Option, { value: 'any' }, t('match_any')),
            ),
          ),
        ),
      ...conditions.rules.flatMap((rule, index) => [
        index > 0 && h('div', { key: `joiner-${index}`, style: styles.joiner, 'aria-hidden': true }, t(conditions.match === 'any' ? 'joiner_any' : 'joiner_all')),
        this.renderRule(rule, index, groups, sourcesByKey, issues[index]),
      ]),
      canNeverMatch(conditions, issues) && h('p', { style: styles.issue, role: 'alert' }, this.label('never_visible')),
      h('div', { style: styles.footer }, h(Button, { icon: 'su-plus', onClick: this.handleAddRule, skin: 'link' }, t('add_rule'))),
    );
  }
}

export default observer(ConditionBuilder);
