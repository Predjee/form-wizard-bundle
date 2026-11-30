import React from 'react';
import { observer } from 'mobx-react';
import { toJS } from 'mobx';
import { Button, Dialog, Form, Grid, Icon, Input } from 'sulu-admin-bundle/components';
import { Renderer } from 'sulu-admin-bundle/containers';
// Sulu does not re-export TextArea from its components index.
import TextArea from 'sulu-admin-bundle/components/TextArea';
import { translate } from 'sulu-admin-bundle/utils';
import {
  addStep, canRemoveStep, fieldRows, fieldsOf, fieldTypeCatalog, load, moveStep, removeStep, save, selectedStep, selectField,
  selectStep, stepDeleteImpact, stepTitle, updateStep,
} from './builderState';
import {
  addField, canMoveField, duplicateField, fieldDeleteImpact, MAIL_SETTING_KEYS, moveField, moveWarnings, removeField,
  updateField,
} from './builderFields';
import { conditionFieldTypes, conditionStatus } from './conditionStatus';
import FieldPalette from './FieldPalette';
import FieldSettings from './FieldSettings';
import { fieldTypeSchema } from './settingsGroups';
import { uuidV7 } from './uuid';

const h = React.createElement;
const t = (key, parameters) => translate(`yiggle_form_wizard.form.builder.${key}`, parameters);

// Sulu's admin palette: borders #e1e1e1, muted text #666, selection #52b6ca, errors #cf3839, radius 3px.
const styles = {
  column: { border: '1px solid #e1e1e1', borderRadius: 3, background: '#fff', minHeight: 240 },
  header: { display: 'flex', alignItems: 'center', justifyContent: 'space-between', gap: 8, padding: '0 8px 0 16px', borderBottom: '1px solid #e1e1e1', minHeight: 42 },
  heading: { margin: 0, padding: '12px 0', color: '#666', fontSize: 12, fontWeight: 700, letterSpacing: '0.04em', textTransform: 'uppercase' },
  list: { listStyle: 'none', margin: 0, padding: 8 },
  stepItem: (dropTarget, fieldTarget) => ({
    display: 'flex', alignItems: 'center', borderRadius: 3,
    boxShadow: fieldTarget ? 'inset 0 0 0 2px #52b6ca' : (dropTarget ? 'inset 0 2px 0 #52b6ca' : 'none'),
  }),
  stepButton: (selected) => ({
    display: 'flex', flex: '1 1 auto', gap: 12, alignItems: 'baseline', minWidth: 0, padding: '8px 12px', border: 0,
    borderLeft: `3px solid ${selected ? '#52b6ca' : 'transparent'}`, borderRadius: 3,
    background: selected ? '#f0f8fa' : 'transparent', font: 'inherit', fontWeight: selected ? 700 : 400,
    textAlign: 'left', cursor: 'pointer',
  }),
  stepNumber: { flex: '0 0 auto', minWidth: 16, color: '#666', fontVariantNumeric: 'tabular-nums' },
  stepTitle: { overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap' },
  stepError: { flex: '0 0 auto', color: '#cf3839' },
  stepBadge: { flex: '0 0 auto', color: '#666' },
  badges: { display: 'flex', flexWrap: 'wrap', gap: 6, alignItems: 'center', marginTop: 4 },
  badge: { display: 'inline-flex', gap: 4, alignItems: 'center', padding: '0 8px', border: '1px solid #e1e1e1', borderRadius: 10, background: '#fff', color: '#666', fontSize: 11, lineHeight: '18px' },
  badgeBroken: { display: 'inline-flex', gap: 4, alignItems: 'center', padding: '0 8px', border: '1px solid #f0c36d', borderRadius: 10, background: '#fdf6e3', color: '#b26a00', fontSize: 11, lineHeight: '18px' },
  settingsGroup: { margin: '16px 0 0', padding: '16px 0 0', borderTop: '1px solid #e1e1e1' },
  settingsGroupHeading: { margin: '0 0 12px', color: '#666', fontSize: 12, fontWeight: 700, letterSpacing: '0.04em', textTransform: 'uppercase' },
  stepActions: { display: 'flex', flex: '0 0 auto', alignItems: 'center' },
  iconButton: (disabled) => ({
    display: 'inline-flex', alignItems: 'center', justifyContent: 'center', width: 28, height: 28, padding: 0, border: 0,
    borderRadius: 3, background: 'transparent', color: disabled ? '#ccc' : '#666', cursor: disabled ? 'default' : 'pointer',
  }),
  dragHandle: { flex: '0 0 auto', padding: '0 4px', color: '#666', cursor: 'grab' },
  fieldItem: (selected, dropTarget) => ({
    borderLeft: `3px solid ${selected ? '#52b6ca' : 'transparent'}`, borderRadius: 3, background: selected ? '#f0f8fa' : 'transparent',
    boxShadow: dropTarget ? 'inset 0 2px 0 #52b6ca' : 'none',
  }),
  fieldRow: { display: 'flex', alignItems: 'center', minHeight: 44 },
  fieldButton: {
    display: 'flex', flex: '1 1 auto', gap: 12, alignItems: 'center', minWidth: 0, padding: '6px 8px', border: 0,
    background: 'transparent', font: 'inherit', textAlign: 'left', cursor: 'pointer',
  },
  fieldIcon: { flex: '0 0 auto', color: '#666' },
  fieldToolbar: { display: 'flex', flexWrap: 'wrap', gap: 16, alignItems: 'center', padding: '0 12px 10px 36px' },
  moveLabel: { display: 'inline-flex', gap: 8, alignItems: 'center', color: '#666', fontSize: 12 },
  moveSelect: { maxWidth: 200, height: 28, padding: '0 6px', border: '1px solid #e1e1e1', borderRadius: 3, background: '#fff', font: 'inherit', fontSize: 12 },
  warning: { display: 'flex', gap: 12, alignItems: 'flex-start', margin: 8, padding: '10px 12px', border: '1px solid #f0c36d', borderRadius: 3, background: '#fdf6e3' },
  warningIcon: { flex: '0 0 auto', color: '#b26a00', paddingTop: 2 },
  warningText: { flex: '1 1 auto', minWidth: 0 },
  warningParagraph: { margin: '0 0 4px' },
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
  state = {
    selectedStep: 0, selectedField: null, deleteIndex: null, dragIndex: null, dropIndex: null, paletteOpen: false,
    fieldDrag: null, fieldDropIndex: null, fieldDropStep: null, deleteField: null, moveWarning: null,
  };

  addFieldButton = null;

  get builder() {
    return selectField(selectStep(load(toJS(this.props.value)), this.state.selectedStep), this.state.selectedField);
  }

  // The Email tab's settings live in the same form, so the builder can tell which mails use a field.
  get mailSettings() {
    const { formInspector } = this.props;

    return formInspector
      ? Object.fromEntries(MAIL_SETTING_KEYS.map((key) => [key, toJS(formInspector.getValueByPath(`/${key}`))]))
      : null;
  }

  commit(next) {
    this.setState({ selectedStep: next.selectedStep, selectedField: next.selectedField });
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

  handleFieldChange = (key, value) => {
    const builder = this.builder;
    this.commit(updateField(builder, builder.selectedField, key, value));
  };

  handleStepConditionsChange = (key, value) => {
    const builder = this.builder;
    this.commit(updateStep(builder, builder.selectedStep, key, value));
  };

  handleFieldFinish = (dataPath, schemaPath) => this.props.onFinish?.(dataPath, schemaPath);

  handleFieldDeselect = () => this.setState({ selectedField: null });

  handlePaletteToggle = () => this.setState(({ paletteOpen }) => ({ paletteOpen: !paletteOpen }));

  handlePaletteClose = () => {
    this.setState({ paletteOpen: false });
    this.addFieldButton?.focus();
  };

  handleFieldTypeSelect = (type) => {
    const title = fieldTypeCatalog(this.props.types).find((candidate) => candidate.key === type)?.title ?? type;
    this.setState({ paletteOpen: false, moveWarning: null });
    this.finish(addField(this.builder, type, title, uuidV7()));
    this.addFieldButton?.focus();
  };

  handleFieldMove(from, to) {
    const builder = this.builder;
    const next = moveField(builder, from, to);
    if (next === builder) {
      return;
    }

    this.finish(next);
    const at = { step: next.selectedStep, field: next.selectedField };
    const warnings = moveWarnings(next.steps, at, this.mailSettings, builder.steps[from.step]?.id ?? null);
    const show = warnings.dependents.length > 0 || warnings.sources.length > 0 || warnings.mail;
    const label = fieldRows(next.steps[at.step], [])[at.field]?.label || t('untitled_field');
    this.setState({ moveWarning: show ? { ...warnings, label } : null });
  }

  handleFieldMoveToStep(index, value) {
    if (value !== '') {
      this.handleFieldMove({ step: this.builder.selectedStep, field: index }, { step: Number(value) });
    }
  }

  handleFieldDuplicate(index) {
    this.finish(duplicateField(this.builder, index, uuidV7()));
  }

  handleFieldDeleteConfirm = () => {
    const { deleteField } = this.state;
    this.setState({ deleteField: null, moveWarning: null });
    this.finish(removeField(this.builder, deleteField));
  };

  handleFieldDeleteCancel = () => this.setState({ deleteField: null });

  handleWarningDismiss = () => this.setState({ moveWarning: null });

  selectStepAt(index) {
    if (index !== this.state.selectedStep) {
      this.setState({ selectedStep: index, selectedField: null });
    }
  }

  dragProps(index) {
    return {
      draggable: true,
      onDragStart: (event) => {
        event.dataTransfer.effectAllowed = 'move';
        event.dataTransfer.setData('text/plain', String(index));
        this.setState({ dragIndex: index });
      },
      onDragOver: (event) => {
        const { fieldDrag } = this.state;
        if (fieldDrag !== null) {
          if (fieldDrag.step !== index && canMoveField(this.builder.steps, fieldDrag, index)) {
            event.preventDefault();
            if (this.state.fieldDropStep !== index) {
              this.setState({ fieldDropStep: index });
            }
          }

          return;
        }
        if (this.state.dragIndex === null) {
          return;
        }
        event.preventDefault();
        if (this.state.dropIndex !== index) {
          this.setState({ dropIndex: index });
        }
      },
      onDragLeave: () => {
        if (this.state.fieldDropStep === index) {
          this.setState({ fieldDropStep: null });
        }
      },
      onDrop: (event) => {
        event.preventDefault();
        const { dragIndex: from, fieldDrag } = this.state;
        this.setState({ dragIndex: null, dropIndex: null, fieldDrag: null, fieldDropIndex: null, fieldDropStep: null });
        if (fieldDrag !== null) {
          this.handleFieldMove(fieldDrag, { step: index });
        } else if (from !== null) {
          this.handleMove(from, index);
        }
      },
      onDragEnd: () => this.setState({ dragIndex: null, dropIndex: null }),
    };
  }

  fieldDragProps(index) {
    return {
      draggable: true,
      onDragStart: (event) => {
        event.stopPropagation();
        event.dataTransfer.effectAllowed = 'move';
        event.dataTransfer.setData('text/plain', String(index));
        this.setState({ fieldDrag: { step: this.builder.selectedStep, field: index } });
      },
      onDragOver: (event) => {
        if (this.state.fieldDrag?.step !== this.builder.selectedStep) {
          return;
        }
        event.preventDefault();
        if (this.state.fieldDropIndex !== index) {
          this.setState({ fieldDropIndex: index });
        }
      },
      onDrop: (event) => {
        event.preventDefault();
        event.stopPropagation();
        const { fieldDrag } = this.state;
        this.setState({ fieldDrag: null, fieldDropIndex: null, fieldDropStep: null });
        if (fieldDrag !== null) {
          this.handleFieldMove(fieldDrag, { step: this.builder.selectedStep, field: index });
        }
      },
      onDragEnd: () => this.setState({ fieldDrag: null, fieldDropIndex: null, fieldDropStep: null }),
    };
  }

  renderSteps(builder) {
    if (builder.steps.length === 0) {
      return empty(t('no_steps'));
    }

    const last = builder.steps.length - 1;
    const removable = canRemoveStep(builder);
    const fieldTypes = conditionFieldTypes(this.props.types);
    const statuses = builder.steps.map((step, index) => conditionStatus(builder.steps, index, null, fieldTypes));

    return h('ol', { style: styles.list }, builder.steps.map((step, index) => {
      const selected = index === builder.selectedStep;
      const title = stepTitle(step) || t('untitled_step');
      const dropTarget = this.state.dropIndex === index && this.state.dragIndex !== index;
      const fieldTarget = this.state.fieldDropStep === index;

      return h('li', { key: step?.id || `index-${index}`, style: styles.stepItem(dropTarget, fieldTarget), ...this.dragProps(index) },
        icon('su-more', styles.dragHandle),
        h('button', {
          type: 'button',
          'aria-current': selected ? 'step' : undefined,
          onClick: () => this.selectStepAt(index),
          style: styles.stepButton(selected),
        },
        h('span', { style: styles.stepNumber }, index + 1),
        h('span', { style: styles.stepTitle }, title),
        this.renderStepConditionIcon(statuses[index]),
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

    const last = rows.length - 1;
    const { fieldDrag, fieldDropIndex } = this.state;
    const fieldTypes = conditionFieldTypes(this.props.types);

    return h('ul', { style: styles.list }, rows.map((row, index) => {
      const selected = index === builder.selectedField;
      const label = row.label || t('untitled_field');
      const dropTarget = fieldDropIndex === index && fieldDrag?.step === builder.selectedStep && fieldDrag.field !== index;
      const move = (to) => this.handleFieldMove({ step: builder.selectedStep, field: index }, { step: builder.selectedStep, field: to });

      return h('li', { key: row.key, style: styles.fieldItem(selected, dropTarget), ...this.fieldDragProps(index) },
        h('div', { style: styles.fieldRow },
          icon('su-more', styles.dragHandle),
          h('button', {
            type: 'button',
            'aria-current': selected ? 'true' : undefined,
            onClick: () => this.setState({ selectedField: selected ? null : index }),
            style: styles.fieldButton,
          },
          icon(row.icon, styles.fieldIcon),
          h('span', { style: styles.fieldText },
            h('span', { style: styles.fieldLabel }, label),
            h('span', { style: styles.fieldType }, row.typeLabel),
            this.renderConditionBadge(conditionStatus(builder.steps, builder.selectedStep, index, fieldTypes)))),
          h('span', { style: styles.stepActions },
            iconButton('su-angle-up', t('move_up', { title: label }), () => move(index - 1), index === 0),
            iconButton('su-angle-down', t('move_down', { title: label }), () => move(index + 1), index === last))),
        selected ? this.renderFieldActions(builder, index, label) : null,
      );
    }));
  }

  renderFieldActions(builder, index, label) {
    const from = { step: builder.selectedStep, field: index };
    const selectId = `fw-builder-move-${index}`;

    return h('div', { role: 'toolbar', 'aria-label': t('field_actions', { label }), style: styles.fieldToolbar },
      builder.steps.length > 1
        ? h('label', { htmlFor: selectId, style: styles.moveLabel }, t('move_to_step'),
          h('select', { id: selectId, value: '', onChange: (event) => this.handleFieldMoveToStep(index, event.target.value), style: styles.moveSelect },
            h('option', { value: '' }, t('choose_step')),
            builder.steps.map((step, stepIndex) => {
              if (stepIndex === builder.selectedStep) {
                return null;
              }
              const allowed = canMoveField(builder.steps, from, stepIndex);
              const title = `${stepIndex + 1}. ${stepTitle(step) || t('untitled_step')}`;

              return h('option', { key: step?.id || stepIndex, value: stepIndex, disabled: !allowed }, allowed ? title : t('step_has_field_name', { title }));
            })))
        : null,
      h(Button, { skin: 'link', icon: 'su-copy', onClick: () => this.handleFieldDuplicate(index) }, t('duplicate_field')),
      h(Button, { skin: 'link', icon: 'su-trash-alt', onClick: () => this.setState({ deleteField: index }) }, t('delete_field')),
    );
  }

  renderMoveWarning() {
    const warning = this.state.moveWarning;
    if (!warning) {
      return null;
    }

    const list = (labels) => h('ul', { style: styles.dialogList }, labels.map((label) => h('li', { key: label }, label)));

    return h('div', { role: 'status', style: styles.warning },
      icon('su-exclamation-triangle', styles.warningIcon),
      h('div', { style: styles.warningText },
        warning.dependents.length > 0 ? h('p', { style: styles.warningParagraph }, t('move_warning_dependents', { label: warning.label })) : null,
        warning.dependents.length > 0 ? list(warning.dependents) : null,
        warning.sources.length > 0 ? h('p', { style: styles.warningParagraph }, t('move_warning_sources', { label: warning.label })) : null,
        warning.sources.length > 0 ? list(warning.sources) : null,
        warning.mail ? h('p', { style: styles.warningParagraph }, t('move_warning_mail', { label: warning.label })) : null),
      iconButton('su-times', t('dismiss_warning'), this.handleWarningDismiss),
    );
  }

  renderSettings(builder) {
    const step = selectedStep(builder);
    if (!step) {
      return empty(t('settings_empty'), 'su-cog');
    }
    if (builder.selectedField !== null) {
      return this.renderFieldSettings(builder);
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
    ), this.renderStepConditions(builder));
  }

  renderStepConditions(builder) {
    const { data, dataPath, error, formInspector, router, schemaPath, showAllErrors, types } = this.props;
    const schema = types?.step?.form?.conditions;
    if (!schema) {
      return null;
    }

    const index = builder.selectedStep;

    return h('section', { 'aria-labelledby': 'fw-builder-step-visibility', style: styles.settingsGroup },
      h('h4', { id: 'fw-builder-step-visibility', style: styles.settingsGroupHeading }, t('settings_group.visibility')),
      h(Renderer, {
        key: selectedStep(builder)?.id || `index-${index}`,
        data,
        dataPath: `${dataPath}/${index}`,
        errors: toJS(error)?.[index] ?? undefined,
        formInspector,
        onChange: this.handleStepConditionsChange,
        onFieldFinish: this.handleFieldFinish,
        onSuccess: undefined,
        router,
        schema: { conditions: { ...schema, colSpan: 12 } },
        schemaPath: `${schemaPath}/types/step/form`,
        showAllErrors,
        value: selectedStep(builder),
      }));
  }

  renderStepConditionIcon(status) {
    if (!status) {
      return null;
    }

    const label = status.broken ? t('condition_broken') : translate('yiggle_form_wizard.form.condition.badge');

    return h('span', { role: 'img', 'aria-label': label, title: label, style: status.broken ? styles.stepError : styles.stepBadge },
      h(Icon, { name: status.broken ? 'su-exclamation-triangle' : 'su-eye' }));
  }

  renderConditionBadge(status) {
    if (!status) {
      return null;
    }

    return h('span', { style: styles.badges },
      h('span', { style: status.broken ? styles.badgeBroken : styles.badge },
        icon(status.broken ? 'su-exclamation-triangle' : 'su-eye'),
        status.broken ? t('condition_broken') : translate('yiggle_form_wizard.form.condition.badge')));
  }

  renderFieldSettings(builder) {
    const { data, dataPath, error, formInspector, router, schemaPath, showAllErrors, types } = this.props;
    const stepIndex = builder.selectedStep;
    const fieldIndex = builder.selectedField;
    const field = fieldsOf(selectedStep(builder))[fieldIndex];
    const row = fieldRows(selectedStep(builder), fieldTypeCatalog(types))[fieldIndex];

    return h(FieldSettings, {
      key: row.key,
      field,
      typeLabel: row.typeLabel,
      schema: fieldTypeSchema(types, field?.type),
      schemaPath: `${schemaPath}/types/step/form/fields/types/${field?.type}/form`,
      dataPath: `${dataPath}/${stepIndex}/fields/${fieldIndex}`,
      data,
      error: toJS(error)?.[stepIndex]?.fields?.[fieldIndex],
      formInspector,
      router,
      showAllErrors,
      onChange: this.handleFieldChange,
      onFinish: this.handleFieldFinish,
      onBack: this.handleFieldDeselect,
    });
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

  renderFieldDeleteDialog(builder) {
    const index = this.state.deleteField;
    const step = selectedStep(builder);
    const field = index === null ? null : (fieldRows(step, [])[index] ?? null);
    const impact = field
      ? fieldDeleteImpact(builder.steps, { step: builder.selectedStep, field: index }, this.mailSettings)
      : { dependents: [], mails: [], prefill: '' };
    const list = (labels) => h('ul', { style: styles.dialogList }, labels.map((label) => h('li', { key: label }, label)));

    return h(Dialog, {
      open: field !== null,
      title: t('delete_field_dialog_title', { label: field?.label || t('untitled_field') }),
      confirmText: translate('sulu_admin.delete'),
      cancelText: translate('sulu_admin.cancel'),
      onConfirm: this.handleFieldDeleteConfirm,
      onCancel: this.handleFieldDeleteCancel,
    },
    h('p', null, t('delete_field_dialog_text')),
    impact.dependents.length > 0 ? h('div', null, h('p', null, t('delete_field_dialog_conditions')), list(impact.dependents)) : null,
    impact.mails.length > 0 ? h('div', null, h('p', null, t('delete_field_dialog_mails')), list(impact.mails.map((kind) => t(`mail_kind.${kind}`)))) : null,
    impact.prefill !== '' ? h('p', null, t('delete_field_dialog_prefill', { name: impact.prefill })) : null,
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
          this.renderMoveWarning(),
          this.renderFields(builder))),
        h(Grid.Item, { colSpan: 4 }, h('section', { 'aria-labelledby': 'fw-builder-settings', style: styles.column },
          h('div', { style: styles.header }, h('h3', { id: 'fw-builder-settings', style: styles.heading }, t('settings'))),
          this.renderSettings(builder))),
      ),
      this.renderDeleteDialog(builder),
      this.renderFieldDeleteDialog(builder),
    );
  }
}

export default observer(StepsBuilder);
