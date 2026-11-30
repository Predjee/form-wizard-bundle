import React from 'react';
import { observer } from 'mobx-react';
import { toJS } from 'mobx';
import { Button, Dialog, Form, Grid, Icon, Input, TextArea } from 'sulu-admin-bundle/components';
import { translate } from 'sulu-admin-bundle/utils';
import {
  addStep, canRemoveStep, fieldRows, fieldTypeCatalog, load, moveStep, removeStep, save, selectedStep, selectStep,
  stepDeleteImpact, stepTitle, updateStep,
} from './builderState';
import FieldPalette from './FieldPalette';
import { uuidV7 } from './uuid';

const h = React.createElement;
const t = (key, parameters) => translate(`yiggle_form_wizard.form.builder.${key}`, parameters);

// Sulu's admin palette: borders #e1e1e1, muted text #666, selection #52b6ca, errors #cf3839, radius 3px.
const styles = {
  column: { border: '1px solid #e1e1e1', borderRadius: 3, background: '#fff', minHeight: 240 },
  header: { display: 'flex', alignItems: 'center', justifyContent: 'space-between', gap: 8, padding: '0 8px 0 16px', borderBottom: '1px solid #e1e1e1', minHeight: 42 },
  heading: { margin: 0, padding: '12px 0', color: '#666', fontSize: 12, fontWeight: 700, letterSpacing: '0.04em', textTransform: 'uppercase' },
  list: { listStyle: 'none', margin: 0, padding: 8 },
  stepItem: (dropTarget) => ({ display: 'flex', alignItems: 'center', borderRadius: 3, boxShadow: dropTarget ? 'inset 0 2px 0 #52b6ca' : 'none' }),
  stepButton: (selected) => ({
    display: 'flex', flex: '1 1 auto', gap: 12, alignItems: 'baseline', minWidth: 0, padding: '8px 12px', border: 0,
    borderLeft: `3px solid ${selected ? '#52b6ca' : 'transparent'}`, borderRadius: 3,
    background: selected ? '#f0f8fa' : 'transparent', font: 'inherit', fontWeight: selected ? 700 : 400,
    textAlign: 'left', cursor: 'pointer',
  }),
  stepNumber: { flex: '0 0 auto', minWidth: 16, color: '#666', fontVariantNumeric: 'tabular-nums' },
  stepTitle: { overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap' },
  stepError: { flex: '0 0 auto', color: '#cf3839' },
  stepActions: { display: 'flex', flex: '0 0 auto', alignItems: 'center' },
  iconButton: (disabled) => ({
    display: 'inline-flex', alignItems: 'center', justifyContent: 'center', width: 28, height: 28, padding: 0, border: 0,
    borderRadius: 3, background: 'transparent', color: disabled ? '#ccc' : '#666', cursor: disabled ? 'default' : 'pointer',
  }),
  dragHandle: { flex: '0 0 auto', padding: '0 4px', color: '#666', cursor: 'grab' },
  field: { display: 'flex', gap: 12, alignItems: 'center', padding: '8px 12px', borderBottom: '1px solid #f2f2f2' },
  fieldIcon: { flex: '0 0 auto', color: '#666' },
  fieldText: { display: 'flex', flexDirection: 'column', minWidth: 0 },
  fieldLabel: { overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap' },
  fieldType: { color: '#666', fontSize: 12 },
  settings: { padding: 16 },
  empty: { margin: 0, padding: '24px 16px', color: '#666', textAlign: 'center' },
  emptyIcon: { display: 'block', marginBottom: 8, fontSize: 20 },
  dialogList: { margin: '8px 0 0', paddingLeft: 20, textAlign: 'left' },
};

const empty = (text, iconName) =>
  h('p', { style: styles.empty }, iconName ? icon(iconName, styles.emptyIcon) : null, text);

// Sulu's Icon labels itself with its icon name, so decorative icons are wrapped and hidden from screen readers.
const icon = (name, style) => h('span', { 'aria-hidden': true, style }, h(Icon, { name }));

// Native button: Sulu's Button does not pass an accessible label through.
const iconButton = (name, label, onClick, disabled = false) =>
  h('button', { type: 'button', onClick, disabled, 'aria-label': label, title: label, style: styles.iconButton(disabled) }, icon(name));

/**
 * Visual form builder for the `steps` value (ADR 014). Every change goes through `onChange` with the whole
 * `steps` value, so Sulu's form view keeps handling dirty state, validation and saving.
 */
class StepsBuilder extends React.Component {
  state = { selectedStep: 0, deleteIndex: null, dragIndex: null, dropIndex: null, paletteOpen: false };

  addFieldButton = null;

  get builder() {
    return selectStep(load(toJS(this.props.value)), this.state.selectedStep);
  }

  commit(next) {
    this.setState({ selectedStep: next.selectedStep });
    this.props.onChange(save(next));
  }

  finish(next) {
    this.commit(next);
    this.props.onFinish?.();
  }

  stepHasError(index) {
    return Boolean(toJS(this.props.error)?.[index]?.title);
  }

  handleAdd = () => this.finish(addStep(this.builder, uuidV7()));

  handleMove(from, to) {
    this.finish(moveStep(this.builder, from, to));
  }

  handleDeleteConfirm = () => {
    const { deleteIndex } = this.state;
    this.setState({ deleteIndex: null });
    this.finish(removeStep(this.builder, deleteIndex));
  };

  handleDeleteCancel = () => this.setState({ deleteIndex: null });

  handleStepChange(key, value) {
    const builder = this.builder;
    this.commit(updateStep(builder, builder.selectedStep, key, value ?? ''));
  }

  handleStepBlur = () => this.props.onFinish?.();

  handlePaletteToggle = () => this.setState(({ paletteOpen }) => ({ paletteOpen: !paletteOpen }));

  handlePaletteClose = () => {
    this.setState({ paletteOpen: false });
    this.addFieldButton?.focus();
  };

  // Adding the chosen field type to the step follows in FW-905.
  handleFieldTypeSelect = () => this.handlePaletteClose();

  dragProps(index) {
    return {
      draggable: true,
      onDragStart: (event) => {
        event.dataTransfer.effectAllowed = 'move';
        event.dataTransfer.setData('text/plain', String(index));
        this.setState({ dragIndex: index });
      },
      onDragOver: (event) => {
        if (this.state.dragIndex === null) {
          return;
        }
        event.preventDefault();
        if (this.state.dropIndex !== index) {
          this.setState({ dropIndex: index });
        }
      },
      onDrop: (event) => {
        event.preventDefault();
        const from = this.state.dragIndex;
        this.setState({ dragIndex: null, dropIndex: null });
        if (from !== null) {
          this.handleMove(from, index);
        }
      },
      onDragEnd: () => this.setState({ dragIndex: null, dropIndex: null }),
    };
  }

  renderSteps(builder) {
    if (builder.steps.length === 0) {
      return empty(t('no_steps'));
    }

    const last = builder.steps.length - 1;
    const removable = canRemoveStep(builder);

    return h('ol', { style: styles.list }, builder.steps.map((step, index) => {
      const selected = index === builder.selectedStep;
      const title = stepTitle(step) || t('untitled_step');
      const dropTarget = this.state.dropIndex === index && this.state.dragIndex !== index;

      return h('li', { key: step?.id || `index-${index}`, style: styles.stepItem(dropTarget), ...this.dragProps(index) },
        icon('su-more', styles.dragHandle),
        h('button', {
          type: 'button',
          'aria-current': selected ? 'step' : undefined,
          onClick: () => this.setState({ selectedStep: index }),
          style: styles.stepButton(selected),
        },
        h('span', { style: styles.stepNumber }, index + 1),
        h('span', { style: styles.stepTitle }, title),
        this.stepHasError(index)
          ? h('span', { role: 'img', 'aria-label': t('step_has_errors'), title: t('step_has_errors'), style: styles.stepError }, h(Icon, { name: 'su-exclamation-triangle' }))
          : null),
        h('span', { style: styles.stepActions },
          iconButton('su-angle-up', t('move_up', { title }), () => this.handleMove(index, index - 1), index === 0),
          iconButton('su-angle-down', t('move_down', { title }), () => this.handleMove(index, index + 1), index === last),
          iconButton('su-trash-alt', removable ? t('delete_step', { title }) : t('last_step'), () => this.setState({ deleteIndex: index }), !removable)),
      );
    }));
  }

  renderFields(builder) {
    const step = selectedStep(builder);
    const rows = fieldRows(step, fieldTypeCatalog(this.props.types));
    if (rows.length === 0) {
      return empty(step ? t('no_fields') : t('no_steps'));
    }

    return h('ul', { style: styles.list }, rows.map((row) => h('li', { key: row.key, style: styles.field },
      icon(row.icon, styles.fieldIcon),
      h('span', { style: styles.fieldText },
        h('span', { style: styles.fieldLabel }, row.label || t('untitled_field')),
        h('span', { style: styles.fieldType }, row.typeLabel)),
    )));
  }

  renderSettings(builder) {
    const step = selectedStep(builder);
    if (!step) {
      return empty(t('settings_empty'), 'su-cog');
    }

    const titleError = this.stepHasError(builder.selectedStep);

    return h('div', { style: styles.settings }, h(Form, null,
      h(Form.Field, { id: 'fw-builder-step-title', label: t('step_title'), required: true, error: titleError ? t('step_title_required') : undefined },
        h(Input, {
          id: 'fw-builder-step-title',
          value: typeof step.title === 'string' ? step.title : '',
          valid: !titleError,
          onChange: (value) => this.handleStepChange('title', value),
          onBlur: this.handleStepBlur,
        })),
      h(Form.Field, { id: 'fw-builder-step-instruction', label: t('step_instruction') },
        h(TextArea, {
          id: 'fw-builder-step-instruction',
          value: typeof step.stepInstruction === 'string' ? step.stepInstruction : '',
          onChange: (value) => this.handleStepChange('stepInstruction', value),
          onBlur: this.handleStepBlur,
        })),
    ));
  }

  renderDeleteDialog(builder) {
    const { deleteIndex } = this.state;
    const step = deleteIndex === null ? null : builder.steps[deleteIndex];
    const impact = step ? stepDeleteImpact(builder.steps, deleteIndex) : { fields: 0, dependents: [] };

    return h(Dialog, {
      open: step !== null,
      title: t('delete_dialog_title', { title: stepTitle(step) || t('untitled_step') }),
      confirmText: translate('sulu_admin.delete'),
      cancelText: translate('sulu_admin.cancel'),
      onConfirm: this.handleDeleteConfirm,
      onCancel: this.handleDeleteCancel,
    },
    h('p', null, t('delete_dialog_fields', { count: impact.fields })),
    impact.dependents.length > 0
      ? h('div', null, h('p', null, t('delete_dialog_conditions')), h('ul', { style: styles.dialogList }, impact.dependents.map((label) => h('li', { key: label }, label))))
      : null,
    );
  }

  render() {
    const builder = this.builder;

    return h(React.Fragment, null,
      h(Grid, null,
        h(Grid.Item, { colSpan: 3 }, h('section', { 'aria-labelledby': 'fw-builder-steps', style: styles.column },
          h('div', { style: styles.header },
            h('h3', { id: 'fw-builder-steps', style: styles.heading }, t('steps')),
            h(Button, { skin: 'link', icon: 'su-plus-circle', onClick: this.handleAdd }, t('add_step'))),
          this.renderSteps(builder))),
        h(Grid.Item, { colSpan: 5 }, h('section', { 'aria-labelledby': 'fw-builder-fields', style: styles.column },
          h('div', { style: styles.header },
            h('h3', { id: 'fw-builder-fields', style: styles.heading }, t('fields')),
            h(Button, {
              skin: 'link',
              icon: 'su-plus-circle',
              active: this.state.paletteOpen,
              disabled: !selectedStep(builder),
              showDropdownIcon: true,
              buttonRef: (button) => { this.addFieldButton = button; },
              onClick: this.handlePaletteToggle,
            }, t('add_field'))),
          this.state.paletteOpen && selectedStep(builder)
            ? h(FieldPalette, { catalog: fieldTypeCatalog(this.props.types), onSelect: this.handleFieldTypeSelect, onClose: this.handlePaletteClose })
            : null,
          this.renderFields(builder))),
        h(Grid.Item, { colSpan: 4 }, h('section', { 'aria-labelledby': 'fw-builder-settings', style: styles.column },
          h('div', { style: styles.header }, h('h3', { id: 'fw-builder-settings', style: styles.heading }, t('settings'))),
          this.renderSettings(builder))),
      ),
      this.renderDeleteDialog(builder),
    );
  }
}

export default observer(StepsBuilder);
