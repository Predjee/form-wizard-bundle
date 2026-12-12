import React from 'react';
import { Input } from 'sulu-admin-bundle/components';
import VariablePicker from './VariablePicker';
import { space } from '../../shared/ui';
import { insertAt } from './mailVariables';

const h = React.createElement;
const style = { display: 'grid', gap: space.s, justifyItems: 'start' };

export default class MailSubjectField extends React.Component {
  input = null;

  setInput = (input) => {
    this.input = input;
  };

  handleInsert = (variable) => {
    const { onChange, onFinish, value } = this.props;
    const { value: next, cursor } = insertAt(value, variable, this.input?.selectionStart, this.input?.selectionEnd);

    onChange(next);
    onFinish();
    requestAnimationFrame(() => {
      this.input?.focus();
      this.input?.setSelectionRange(cursor, cursor);
    });
  };

  render() {
    const { dataPath, disabled, formInspector, onChange, onFinish, value } = this.props;

    return h(
      'div',
      { style },
      h(Input, { id: dataPath, disabled: !!disabled, inputRef: this.setInput, onBlur: onFinish, onChange, value: value ?? '' }),
      h(VariablePicker, { formInspector, onInsert: this.handleInsert }),
    );
  }
}
