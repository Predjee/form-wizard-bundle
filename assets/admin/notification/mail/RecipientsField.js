import React from 'react';
import { observer } from 'mobx-react';
import { toJS } from 'mobx';
import { translate } from 'sulu-admin-bundle/utils';
import { Button, color, fontSize, space } from '../../shared/ui';
import RecipientCard from './RecipientCard';
import { newRecipient, rowsOf } from './recipientRows';

const h = React.createElement;

const styles = {
  list: { display: 'flex', flexDirection: 'column', gap: space.l },
  empty: { margin: 0, color: color.muted, fontSize: fontSize.body },
};

/**
 * Who receives the mail to the organisation: one card per recipient, stored as the same rows as before.
 */
class RecipientsField extends React.Component {
  focusIndex = null;

  emailInputs = new Map();

  componentDidUpdate() {
    const input = this.focusIndex === null ? undefined : this.emailInputs.get(this.focusIndex);
    if (input) {
      input.focus();
      this.focusIndex = null;
    }
  }

  get rows() {
    return rowsOf(toJS(this.props.value));
  }

  update(rows) {
    this.props.onChange(rows);
    this.props.onFinish?.();
  }

  handleFinish = () => this.props.onFinish?.();

  handleAdd = () => {
    this.focusIndex = this.rows.length;
    this.update([...this.rows, newRecipient()]);
  };

  emailRef = (index) => (element) => {
    if (element) {
      this.emailInputs.set(index, element);
    } else {
      this.emailInputs.delete(index);
    }
  };

  handleChange = (index) => (row) => this.update(this.rows.map((current, position) => (position === index ? row : current)));

  handleRemove = (index) => () => this.update(this.rows.filter((_, position) => position !== index));

  render() {
    const { dataPath, disabled, formInspector, schemaOptions } = this.props;
    const rows = this.rows;

    return h('div', { style: styles.list },
      rows.length === 0 ? h('p', { style: styles.empty }, translate('yiggle_hive.form.email.recipients_empty')) : null,
      rows.map((row, index) => h(RecipientCard, {
        key: index,
        index,
        row,
        disabled,
        dataPath,
        formInspector,
        schemaOptions,
        onEmailRef: this.emailRef(index),
        onChange: this.handleChange(index),
        onFinish: this.handleFinish,
        onRemove: this.handleRemove(index),
      })),
      h('div', null, h(Button, { icon: 'plus', disabled, onClick: this.handleAdd }, translate('yiggle_hive.form.email.recipient_add'))));
  }
}

export default observer(RecipientsField);
