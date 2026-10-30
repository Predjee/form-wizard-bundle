import React from 'react';
import { Input } from 'sulu-admin-bundle/components';
import VariablePicker from './VariablePicker';
import { insertAt } from './mailVariables';

const h = React.createElement;

// A single-line text field with an "Insert data" button that inserts at the cursor.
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
    requestAnimationFrame(() => this.input?.setSelectionRange(cursor, cursor));
  };

  render() {
    const { disabled, formInspector, onChange, onFinish, value } = this.props;

    return h(
      'div',
      null,
      h(Input, { disabled: !!disabled, inputRef: this.setInput, onBlur: onFinish, onChange, value: value ?? '' }),
      h(VariablePicker, { formInspector, onInsert: this.handleInsert }),
    );
  }
}
