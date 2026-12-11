import React from 'react';
import { translate } from 'sulu-admin-bundle/utils';
import ConditionBuilder from '../../form/ConditionBuilder';
import { Button, Card, Select, color, fontSize, space } from '../../shared/ui';
import { RECEIVER_TYPES, nameOf, receiverTypeOf } from './recipientRows';

const h = React.createElement;
const t = (key, parameters) => translate(`yiggle_hive.form.email.${key}`, parameters);

const styles = {
  card: { display: 'grid', gap: space.m },
  head: { display: 'flex', alignItems: 'center', justifyContent: 'space-between', gap: space.s },
  title: { margin: 0, color: color.ink, fontSize: fontSize.body, fontWeight: 700 },
  fields: { display: 'grid', gridTemplateColumns: 'repeat(auto-fit, minmax(180px, 1fr))', gap: space.m },
  rule: { display: 'grid', gap: space.s, paddingTop: space.m, borderTop: `1px solid ${color.line}` },
  subtitle: { margin: 0, color: color.ink, fontSize: fontSize.body, fontWeight: 600 },
};

/**
 * One recipient of the mail to the organisation: address, name, how it receives the mail and when.
 */
export default class RecipientCard extends React.Component {
  get id() {
    return `hive-recipient-${this.props.index}`;
  }

  change(changes) {
    this.props.onChange({ ...this.props.row, ...changes });
  }

  handleEmail = (event) => this.change({ email: event.target.value });

  handleName = (event) => this.change({ name: nameOf(event.target.value) });

  handleReceiverType = (receiverType) => this.change({ receiverType });

  handleConditions = (conditions) => this.change({ conditions });

  renderInput(name, label, attributes) {
    return h('div', null,
      h('label', { className: 'yh-label', htmlFor: `${this.id}-${name}` }, label),
      h('input', { id: `${this.id}-${name}`, className: 'yh-input', autoComplete: 'off', disabled: this.props.disabled, ...attributes }));
  }

  render() {
    const { index, row, disabled, dataPath, formInspector, schemaOptions, onEmailRef, onFinish, onRemove } = this.props;

    return h(Card, { role: 'group', 'aria-labelledby': `${this.id}-title` },
      h('div', { style: styles.card },
        h('div', { style: styles.head },
          h('h3', { id: `${this.id}-title`, style: styles.title }, t('recipient_title', { number: index + 1 })),
          h(Button, { variant: 'ghost', small: true, iconOnly: true, icon: 'trash', disabled, onClick: onRemove }, t('recipient_remove'))),
        h('div', { style: styles.fields },
          this.renderInput('email', t('receiver_email'), {
            ref: onEmailRef, type: 'email', inputMode: 'email', required: true, value: row.email ?? '', onChange: this.handleEmail,
          }),
          this.renderInput('name', t('receiver_name'), { type: 'text', value: row.name ?? '', onChange: this.handleName }),
          h('div', null,
            h('label', { className: 'yh-label', htmlFor: `${this.id}-type` }, t('recipient_receives')),
            h(Select, {
              id: `${this.id}-type`,
              value: receiverTypeOf(row),
              items: RECEIVER_TYPES.map((type) => ({ value: type, label: t(`choices.${type}`) })),
              disabled,
              onChange: this.handleReceiverType,
            }))),
        h('div', { role: 'group', 'aria-labelledby': `${this.id}-rule`, style: styles.rule },
          h('h4', { id: `${this.id}-rule`, style: styles.subtitle }, translate('yiggle_hive.form.condition.receiver_title')),
          h(ConditionBuilder, {
            value: row.conditions ?? null,
            dataPath: `${dataPath}/${index}/conditions`,
            formInspector,
            schemaOptions: { ...schemaOptions, scope: { name: 'scope', value: 'receiver' } },
            disabled,
            onChange: this.handleConditions,
            onFinish,
          }))));
  }
}
