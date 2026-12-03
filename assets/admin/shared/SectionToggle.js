import React from 'react';
import { toJS } from 'mobx';
import { observer } from 'mobx-react';
import { translate } from 'sulu-admin-bundle/utils';
import { onSaveResult } from './saveErrors';
import { hasFieldErrors, isOpen, opensForSaveError, sectionKeysOf, summaryOf, takeOpenRequest } from './sectionToggleState';
import { Card, color, fontSize, radius, space } from './ui';

const h = React.createElement;

const SUMMARIES = '/_summaries';

const styles = {
  row: { display: 'flex', flexWrap: 'wrap', alignItems: 'center', justifyContent: 'space-between', gap: space.s },
  summary: { margin: 0, flex: '1 1 240px', minWidth: 0, color: color.text, fontSize: fontSize.body },
  button: {
    flex: '0 0 auto',
    padding: `${space.xs}px ${space.s}px`,
    border: 0,
    borderRadius: radius.control,
    background: 'transparent',
    color: color.accent,
    fontSize: fontSize.body,
    fontWeight: 700,
    cursor: 'pointer',
  },
};

/**
 * First field of a collapsed settings section (ADR 017): says how the section stands and opens or closes it. Its
 * value is a reserved payload key the server never stores, so it is set like a server value and opening a section
 * does not count as an unsaved change. A section opens itself when a save is refused for one of its settings.
 */
class SectionToggle extends React.Component {
  componentDidMount() {
    this.stopSaveResult = onSaveResult(this.props.formInspector?.formStore, this.handleSaveResult);
    if (!isOpen(this.props.value) && takeOpenRequest(this.props.schemaOptions?.section?.value)) {
      this.setOpen(true);
    }
    this.openOnFieldErrors();
  }

  componentDidUpdate() {
    this.openOnFieldErrors();
  }

  componentWillUnmount() {
    this.stopSaveResult?.();
  }

  get keys() {
    return sectionKeysOf(this.props.schemaOptions?.fields);
  }

  get fieldErrors() {
    return toJS(this.props.formInspector?.errors);
  }

  setOpen(open) {
    this.props.onChange(open, { isServerValue: true });
  }

  openOnFieldErrors() {
    if (!isOpen(this.props.value) && hasFieldErrors(this.fieldErrors, this.keys)) {
      this.setOpen(true);
    }
  }

  handleSaveResult = (error) => {
    if (error && !isOpen(this.props.value) && opensForSaveError(error, this.keys)) {
      this.setOpen(true);
    }
  };

  handleToggle = () => this.setOpen(!isOpen(this.props.value));

  render() {
    const { formInspector, schemaOptions, value } = this.props;
    const open = isOpen(value);
    // Read here so the observer re-renders, and componentDidUpdate opens the section, once Sulu reports errors.
    this.fieldErrors;
    const summary = summaryOf(toJS(formInspector?.getValueByPath(SUMMARIES)), schemaOptions?.section?.value);
    const label = translate(open ? 'yiggle_form_wizard.form.settings.section_close' : 'yiggle_form_wizard.form.settings.section_change');

    return h(Card, null,
      h('div', { style: styles.row },
        h('p', { style: styles.summary }, summary ? translate(summary.key, summary.parameters) : null),
        h('button', { type: 'button', style: styles.button, 'aria-expanded': open, onClick: this.handleToggle }, label)));
  }
}

export default observer(SectionToggle);
