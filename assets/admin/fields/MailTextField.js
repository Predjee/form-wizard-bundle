import React from 'react';
import { fieldRegistry } from 'sulu-admin-bundle/containers';
import VariablePicker from './VariablePicker';

const h = React.createElement;

// Sulu's text editor with an "Insert data" button that inserts at the cursor of the CKEditor instance.
export default class MailTextField extends React.Component {
  root = null;

  setRoot = (root) => {
    this.root = root;
  };

  handleInsert = (variable) => {
    const editor = this.root?.querySelector('.ck-editor__editable')?.ckeditorInstance;

    if (editor) {
      editor.model.change((writer) => editor.model.insertContent(writer.createText(variable)));
      editor.editing.view.focus();

      return;
    }

    const { onChange, onFinish, value } = this.props;
    onChange(`${value ?? ''}<p>${variable}</p>`);
    onFinish();
  };

  render() {
    const TextEditor = fieldRegistry.get('text_editor');

    return h('div', { ref: this.setRoot }, h(TextEditor, this.props), h(VariablePicker, { formInspector: this.props.formInspector, onInsert: this.handleInsert }));
  }
}
