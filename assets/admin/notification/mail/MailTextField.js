import React from 'react';
import { toJS } from 'mobx';
import { fieldRegistry } from 'sulu-admin-bundle/containers';
import { translate } from 'sulu-admin-bundle/utils';
import { space } from '../../shared/ui';
import VariablePicker from './VariablePicker';
import { setVariableLabels } from './MailVariablePlugin';
import { generalVariables, mailVariables, variableLabels, wrapTokens } from './mailVariables';

const SIMPLE_VARIABLE = /^\{\{([^#/{}][^{}]*)\}\}$/;

const h = React.createElement;

export default class MailTextField extends React.Component {
  root = null;

  setRoot = (root) => {
    this.root = root;
  };

  handleInsert = (variable) => {
    const editor = this.root?.querySelector('.ck-editor__editable')?.ckeditorInstance;

    // A repeat block spans several lines: insert it as paragraphs.
    const html = variable.split('\n').map((line) => `<p>${line}</p>`).join('');

    const simple = SIMPLE_VARIABLE.exec(variable);
    if (editor && simple && editor.commands.get('insertFwVariable')) {
      editor.execute('insertFwVariable', { name: simple[1] });
      editor.editing.view.focus();

      return;
    }

    if (editor) {
      if (variable.includes('\n')) {
        editor.model.insertContent(editor.data.toModel(editor.data.processor.toView(html)));
      } else {
        editor.model.change((writer) => editor.model.insertContent(writer.createText(variable)));
      }
      editor.editing.view.focus();

      return;
    }

    const { onChange, onFinish, value } = this.props;
    onChange(`${value ?? ''}${html}`);
    onFinish();
  };

  render() {
    const TextEditor = fieldRegistry.get('text_editor');
    const t = (key) => translate(`yiggle_hive.form.mail_variables.${key}`);
    setVariableLabels(variableLabels(mailVariables(toJS(this.props.formInspector.getValueByPath('/steps')) ?? [], {
      step: translate('yiggle_hive.form.condition.step'),
      general: Object.fromEntries(generalVariables(toJS(this.props.formInspector.getValueByPath('/mailVariables'))).map((name) => [name, t(name)])),
      group: Object.fromEntries(['repeat', 'list', 'count', 'all', 'in_block'].map((name) => [name, t(`group_${name}`)])),
    }, true)));

    return h(
      'div',
      { ref: this.setRoot, style: { display: 'grid', gap: space.s, justifyItems: 'stretch' } },
      h(TextEditor, { ...this.props, value: typeof this.props.value === 'string' ? wrapTokens(this.props.value) : this.props.value }),
      h('div', null, h(VariablePicker, { blocks: true, formInspector: this.props.formInspector, onInsert: this.handleInsert })),
    );
  }
}
