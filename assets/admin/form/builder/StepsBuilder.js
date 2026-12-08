import React from 'react';
import { observer } from 'mobx-react';
import { computed, toJS } from 'mobx';
import { Button, Dialog, Form, Icon, Input } from 'sulu-admin-bundle/components';
import { Renderer } from 'sulu-admin-bundle/containers';
// Sulu does not re-export TextArea from its components index.
import TextArea from 'sulu-admin-bundle/components/TextArea';
import { translate } from 'sulu-admin-bundle/utils';
import {
  addStep, canRemoveStep, fieldRows, fieldsOf, fieldTypeCatalog, isPricedType, load, moveStep, removeStep, rowFieldRows, rowFieldsOf, save,
  selectedStep, selectField, selectRow, selectStep, stepDeleteImpact, stepTitle, updateStep,
} from './builderState';
import {
  addRowField, duplicateRowField, moveRowField, removeRowField, rowFieldDeleteImpact, rowFieldsSchema, rowFieldTypeSchema,
  rowTypeCatalog, updateRowField,
} from './builderRows';
import {
  addField, canMoveField, duplicateField, fieldDeleteImpact, MAIL_SETTING_KEYS, moveField, moveWarnings, removeField,
  updateField,
} from './builderFields';
import { focusId, focusMarked, itemKey, moveButtonAfter, positionAfterDelete } from './builderFocus';
import { conditionFieldTypes, conditionStatuses } from './conditionStatus';
import { definitionProblems, serverProblem } from './definitionProblems';
import { isNameLocked, isSaved, savedNames, submissionsOf } from './fieldNames';
import FieldNameSetting from './FieldNameSetting';
import FieldPalette from './FieldPalette';
import FieldSettings from './FieldSettings';
import { readOnlyGroup } from './readOnlyGroup';
import { memoizeLast } from './memoizeLast';
import { onSaveResult } from '../../shared/saveErrors';
import { fieldTypeSchema } from './settingsGroups';
import { uuidV7 } from './uuid';
import { Badge, SectionHeader } from '../../shared/ui';
import { color } from '../../shared/ui/tokens';

const h = React.createElement;
const t = (key, parameters) => translate(`yiggle_hive.form.builder.${key}`, parameters);

// Colours come from the shared tokens (ADR 024), aligned with Sulu's admin palette.
const styles = {
  root: { fontSize: 14, lineHeight: 1.45, color: color.text, overflowWrap: 'break-word' },
  header: { display: 'flex', alignItems: 'center', justifyContent: 'space-between', gap: 8, padding: '0 8px 0 16px', borderBottom: `1px solid ${color.border}`, minHeight: 48 },
  heading: { margin: 0, padding: '12px 0', color: color.muted, fontSize: 12, fontWeight: 700 },
  list: { listStyle: 'none', margin: 0, padding: 8 },
  stepNumber: (selected) => ({
    display: 'inline-flex', flex: '0 0 auto', alignItems: 'center', justifyContent: 'center', minWidth: 24, height: 24,
    padding: '0 6px', borderRadius: 12, background: selected ? color.text : color.border, color: selected ? color.surface : color.text,
    fontSize: 12, fontWeight: 700, fontVariantNumeric: 'tabular-nums',
  }),
  stepHeader: (selected) => ({
    display: 'flex', alignItems: 'center', gap: 4, margin: 8, borderLeft: `3px solid ${selected ? color.accent : 'transparent'}`,
    borderRadius: 3, background: selected ? color.accentWash : undefined,
  }),
  stepHeaderButton: {
    display: 'flex', flex: '1 1 auto', flexDirection: 'column', alignItems: 'flex-start', gap: 2, minWidth: 0, minHeight: 64,
    padding: '10px 12px', border: 0, background: 'transparent', color: 'inherit', font: 'inherit', textAlign: 'left', cursor: 'pointer',
  },
  eyebrow: { display: 'block', color: color.muted, fontSize: 12, fontWeight: 400 },
  stepHeaderTitle: { display: 'block', maxWidth: '100%', overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap', fontSize: 16, fontWeight: 700 },
  stepHeaderHint: { display: 'inline-flex', gap: 6, alignItems: 'center', color: color.muted, fontSize: 12 },
  inspectorHeader: { margin: 0, padding: '12px 16px', borderBottom: `1px solid ${color.border}`, borderLeft: `3px solid ${color.accent}`, background: color.surface },
  inspectorTitle: { display: 'block', overflowWrap: 'anywhere', fontSize: 16, fontWeight: 700 },
  stepTitle: { maxWidth: 280, overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap' },
  stepError: { flex: '0 0 auto', color: color.error },
  stepBadge: { flex: '0 0 auto', color: color.muted },
  badges: { display: 'flex', flexWrap: 'wrap', gap: 6, alignItems: 'center', marginTop: 4 },
  settingsGroup: { margin: '16px 0 0', padding: '16px 0 0', borderTop: `1px solid ${color.border}` },
  stepActions: { display: 'flex', flex: '0 0 auto', alignItems: 'center' },
  iconButton: (disabled) => ({
    display: 'inline-flex', alignItems: 'center', justifyContent: 'center', width: 36, height: 36, padding: 0, border: 0,
    borderRadius: 3, background: 'transparent', color: disabled ? color.borderStrong : color.muted, cursor: disabled ? 'default' : 'pointer',
  }),
  dragHandle: { flex: '0 0 auto', padding: '0 4px', color: color.muted, cursor: 'grab' },
  fieldItem: (selected, dropTarget) => ({
    borderLeft: `3px solid ${selected ? color.accent : 'transparent'}`, borderRadius: 3, background: selected ? color.accentWash : undefined,
    boxShadow: dropTarget ? `inset 0 2px 0 ${color.accent}` : 'none',
  }),
  fieldRow: { display: 'flex', alignItems: 'center', minHeight: 48 },
  fieldButton: {
    display: 'flex', flex: '1 1 auto', gap: 12, alignItems: 'center', minWidth: 0, padding: '6px 8px', border: 0,
    background: 'transparent', font: 'inherit', textAlign: 'left', cursor: 'pointer',
  },
  fieldIcon: { flex: '0 0 auto', color: color.muted },
  fieldToolbar: { display: 'flex', flexWrap: 'wrap', gap: 16, alignItems: 'center', padding: '0 12px 10px 36px' },
  moveLabel: { display: 'inline-flex', flexWrap: 'wrap', gap: 8, alignItems: 'center', minWidth: 0, maxWidth: '100%', color: color.muted, fontSize: 12 },
  moveSelect: { minWidth: 0, maxWidth: 'min(240px, 100%)',height: 36, padding: '0 6px', border: `1px solid ${color.border}`, borderRadius: 3, background: color.surface, font: 'inherit', fontSize: 12 },
  warning: { display: 'flex', gap: 12, alignItems: 'flex-start', margin: 8, padding: '10px 12px', border: `1px solid ${color.warningBorder}`, borderRadius: 3, background: color.warningSurface },
  warningIcon: { flex: '0 0 auto', color: color.warningText, paddingTop: 2 },
  warningText: { flex: '1 1 auto', minWidth: 0 },
  warningParagraph: { margin: '0 0 4px' },
  fieldText: { display: 'flex', flexDirection: 'column', minWidth: 0 },
  fieldLabel: { overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap' },
  fieldType: { color: color.muted, fontSize: 12 },
  rowGroup: { margin: '0 8px 10px 36px', padding: '4px 0 4px 12px', borderLeft: `2px solid ${color.border}` },
  rowHeading: { margin: '4px 0', color: color.muted, fontSize: 12, fontWeight: 700 },
  rowList: { listStyle: 'none', margin: 0, padding: 0 },
  rowEmpty: { margin: '4px 0 8px', color: color.muted, fontSize: 12 },
  rowToolbar: { display: 'flex', flexWrap: 'wrap', gap: 16, alignItems: 'center', padding: '0 12px 8px 28px' },
  settings: { padding: 16 },
  empty: { margin: 0, padding: '24px 16px', color: color.muted, textAlign: 'center' },
  emptyIcon: { display: 'block', marginBottom: 8, fontSize: 20 },
  liveForm: { margin: '0 0 16px', padding: '10px 12px', border: `1px solid ${color.borderStrong}`, borderRadius: 3, background: color.accentWash },
  problems: { marginBottom: 16, border: `1px solid ${color.warningBorder}`, borderRadius: 3, background: color.warningSurface },
  problemsToggle: {
    display: 'flex', gap: 10, alignItems: 'center', width: '100%', padding: '10px 12px', border: 0, background: 'transparent',
    font: 'inherit', fontWeight: 700, textAlign: 'left', cursor: 'pointer',
  },
  problemsHint: { flex: '1 1 auto', color: color.muted, fontSize: 12, fontWeight: 400 },
  problemList: { listStyle: 'none', margin: 0, padding: '0 12px 10px 38px' },
  problemLink: (server) => ({
    padding: '4px 0', border: 0, background: 'transparent', color: server ? color.error : color.text, font: 'inherit',
    textAlign: 'left', textDecoration: 'underline', cursor: 'pointer',
  }),
  problemText: (server) => ({ display: 'inline-block', padding: '4px 0', color: server ? color.error : color.text }),
  dialogList: { margin: '8px 0 0', paddingLeft: 20, textAlign: 'left' },
  visuallyHidden: { position: 'absolute', width: 1, height: 1, margin: -1, padding: 0, overflow: 'hidden', clip: 'rect(0 0 0 0)', whiteSpace: 'nowrap', border: 0 },
};

// Inline styles cannot express focus, hover, sticky-in-grid or narrow-screen rules; the host admin may also reset
// outlines on native controls.
const builderCss = `
.fw-steps-builder button:focus-visible, .fw-steps-builder select:focus-visible { outline: 2px solid ${color.accentInk}; outline-offset: 1px; }
.fw-builder-card { container: fw-builder / inline-size; border: 1px solid ${color.borderStrong}; border-radius: 4px; background: ${color.surface}; }
.fw-builder-tabbar { display: flex; flex-wrap: wrap; align-items: flex-end; gap: 4px 8px; padding: 8px 8px 0; border-bottom: 1px solid ${color.borderStrong}; border-radius: 4px 4px 0 0; background: ${color.surfaceSubtle}; }
.fw-builder-tabs { display: flex; flex-wrap: wrap; gap: 4px; min-width: 0; margin: 0; padding: 0; list-style: none; }
.fw-builder-tab-item { display: flex; align-items: center; min-width: 0; max-width: 100%; margin-bottom: -1px; border: 1px solid transparent; border-radius: 4px 4px 0 0; }
.fw-builder-tab-item:hover { background: ${color.border}; }
.fw-builder-tab-item[data-selected] { border-color: ${color.borderStrong}; border-bottom-color: ${color.surface}; background: ${color.surface}; box-shadow: inset 0 3px 0 ${color.accent}; }
.fw-builder-tab-item[data-drop="step"] { box-shadow: inset 3px 0 0 ${color.accent}; }
.fw-builder-tab-item[data-drop="field"] { box-shadow: inset 0 0 0 2px ${color.accent}; }
.fw-builder-tab { display: flex; align-items: center; gap: 8px; min-width: 0; min-height: 46px; padding: 0 14px 0 2px; border: 0; background: transparent; color: ${color.text}; font: inherit; cursor: pointer; }
.fw-builder-tab[aria-selected="true"] { font-weight: 700; }
.fw-builder-tabbar-add { align-self: center; margin-bottom: 4px; }
.fw-builder-body { display: grid; grid-template-columns: minmax(0, 5fr) minmax(0, 7fr); }
.fw-builder-structure { min-width: 0; }
.fw-builder-item:hover { background: ${color.surfaceSubtle}; }
.fw-builder-inspector { min-width: 0; border-left: 1px solid ${color.border}; background: ${color.surfaceSubtle}; }
/* Sulu's Grid pulls its gutter out with margin-right: -20px; that strip is empty, so clip it instead of scrolling. */
.fw-builder-inspector-inner { position: sticky; top: 0; max-height: calc(100vh - 160px); overflow-x: hidden; overflow-y: auto; }
.fw-builder-inspector label { white-space: normal; }
@container fw-builder (max-width: 879px) {
  .fw-builder-body { grid-template-columns: minmax(0, 1fr); }
  .fw-builder-inspector { border-left: 0; border-top: 1px solid ${color.borderStrong}; }
  .fw-builder-inspector-inner { position: static; max-height: none; }
}
`;

const tabId = (key) => `fw-builder-tab-${key}`;

const empty = (text, iconName) =>
  h('p', { style: styles.empty }, iconName ? icon(iconName, styles.emptyIcon) : null, text);

// Sulu's Icon labels itself with its icon name, so decorative icons are wrapped and hidden from screen readers.
const icon = (name, style) => h('span', { 'aria-hidden': true, style }, h(Icon, { name }));

// Native button: Sulu's Button does not pass an accessible label through.
const iconButton = (name, label, onClick, disabled = false, focus = undefined) =>
  h('button', { type: 'button', onClick, disabled, 'aria-label': label, title: label, 'data-fw-focus': focus, style: styles.iconButton(disabled) }, icon(name));

const fieldKeyAt = (steps, step, field) => itemKey(fieldsOf(steps[step])[field], field);
const rowKeyAt = (steps, step, field, row) => `${fieldKeyAt(steps, step, field)}/${itemKey(rowFieldsOf(fieldsOf(steps[step])[field])[row], row)}`;
const fieldLabelAt = (step, field) => fieldRows(step, [])[field]?.label || t('untitled_field');
const rowLabelAt = (group, row) => rowFieldRows(group, [])[row]?.label || t('untitled_field');

// Marks a Sulu component, which does not pass data attributes through, as a focus target.
const focusable = (id, child) => h('span', { 'data-fw-focus': id }, child);

// FormInspector has no way to remove a save handler, so each form registers one that calls its current builder.
const savedListeners = new WeakMap();

/**
 * Visual form builder for the `steps` value (ADR 014). Every change goes through `onChange` with the whole
 * `steps` value, so Sulu's form view keeps handling dirty state, validation and saving.
 */
class StepsBuilder extends React.Component {
  state = {
    selectedStep: 0, selectedField: null, deleteIndex: null, dragIndex: null, dropIndex: null, paletteOpen: false,
    fieldDrag: null, fieldDropIndex: null, fieldDropStep: null, deleteField: null, moveWarning: null,
    selectedRow: null, rowPalette: null, deleteRow: null,
    usage: null, saved: new Map(), unlockedNames: [], nameDialog: null, serverProblem: null, problemsOpen: false,
    announcement: null,
  };

  stopSaveResult = () => {};

  mounted = false;

  root = null;

  pendingFocus = null;

  // Large forms stay fast: the plain copy of the value and everything derived from it are computed once per
  // change, not on every render or selection.
  plainValue = memoizeLast((value) => computed(() => toJS(value), { keepAlive: true }));

  analysis = memoizeLast((steps, types) => {
    const fieldTypes = conditionFieldTypes(types);

    return {
      catalog: fieldTypeCatalog(types),
      statuses: conditionStatuses(steps, fieldTypes),
      problems: definitionProblems(steps, types, fieldTypes),
    };
  });

  componentDidMount() {
    const { formInspector } = this.props;
    if (formInspector && !savedListeners.has(formInspector)) {
      formInspector.addSaveHandler(() => savedListeners.get(formInspector)?.handleSaved());
    }
    if (formInspector) {
      savedListeners.set(formInspector, this);
    }

    this.stopSaveResult = onSaveResult(formInspector?.formStore, this.handleSaveResult);

    this.mounted = true;
    this.setState({ saved: formInspector?.id ? savedNames(toJS(this.props.value)) : new Map() });
    this.loadUsage();
  }

  componentDidUpdate() {
    if (this.pendingFocus !== null && focusMarked(this.root, this.pendingFocus)) {
      this.pendingFocus = null;
    }
  }

  componentWillUnmount() {
    this.mounted = false;
    this.stopSaveResult();
    if (savedListeners.get(this.props.formInspector) === this) {
      savedListeners.delete(this.props.formInspector);
    }
  }

  handleSaved() {
    this.setState({ saved: savedNames(toJS(this.props.value)), unlockedNames: [], nameDialog: null });
    this.loadUsage();
  }

  handleSaveResult = (error) => {
    if (!this.mounted) {
      return;
    }
    const problem = error ? serverProblem(error, toJS(this.props.value)) : null;
    this.setState(({ problemsOpen }) => ({ serverProblem: problem, problemsOpen: problemsOpen || problem !== null }));
  };

  // Until the usage is known, stored names stay read-only.
  loadUsage() {
    const id = this.props.formInspector?.id;
    if (!id) {
      return;
    }

    fetch(`/admin/api/hive/forms/${encodeURIComponent(id)}/field-usage`, { credentials: 'same-origin', headers: { Accept: 'application/json' } })
      .then((response) => (response.ok ? response.json() : null))
      .then((usage) => {
        if (this.mounted && usage) {
          this.setState({ usage });
        }
      })
      .catch(() => {});
  }

  get builder() {
    const builder = selectField(selectStep(load(this.plainValue(this.props.value).get()), this.state.selectedStep), this.state.selectedField);

    return selectRow(builder, this.state.selectedRow);
  }

  // The Email tab's settings live in the same form, so the builder can tell which mails use a field.
  get mailSettings() {
    const { formInspector } = this.props;

    return formInspector
      ? Object.fromEntries(MAIL_SETTING_KEYS.map((key) => [key, toJS(formInspector.getValueByPath(`/${key}`))]))
      : null;
  }

  commit(next) {
    const sameField = next.selectedStep === this.state.selectedStep && next.selectedField === this.state.selectedField;
    this.setState({ selectedStep: next.selectedStep, selectedField: next.selectedField, selectedRow: sameField ? (next.selectedRow ?? null) : null });
    this.props.onChange(save(next));
  }

  // Row operations act on the group at `field`, which becomes the selected field.
  finishRow(next) {
    this.setState({ selectedField: next.selectedField, selectedRow: next.selectedRow });
    this.props.onChange(save(next));
    this.props.onFinish?.();
  }

  groupState(field) {
    const builder = this.builder;

    return field === builder.selectedField ? builder : { ...builder, selectedField: field, selectedRow: null };
  }

  finish(next) {
    this.commit(next);
    this.props.onFinish?.();
  }

  // Focus moves once its target is rendered (componentDidUpdate); the live region reads the announcement.
  afterAction(focus, announcement = null) {
    this.pendingFocus = focus;
    if (announcement !== null) {
      this.setState(({ announcement: previous }) => ({ announcement: { id: (previous?.id ?? 0) + 1, text: announcement } }));
    }
  }

  stepTitleHasError(index) {
    return Boolean(toJS(this.props.error)?.[index]?.title);
  }

  stepHasError(index, problems) {
    return this.stepTitleHasError(index) || problems.some((problem) => problem.step === index);
  }

  analysisOf(steps) {
    return this.analysis(steps, this.props.types);
  }

  problemsOf(steps) {
    const server = this.state.serverProblem;
    const { problems } = this.analysisOf(steps);

    return server ? [server, ...problems] : problems;
  }

  showProblem(problem) {
    if (problem.step === null) {
      return;
    }
    const { steps } = this.builder;
    let target = focusId('step', itemKey(steps[problem.step], problem.step));
    if (problem.row !== null) {
      target = focusId('row', rowKeyAt(steps, problem.step, problem.field, problem.row));
    } else if (problem.field !== null) {
      target = focusId('field', fieldKeyAt(steps, problem.step, problem.field));
    }
    this.afterAction(target);
    this.setState({ selectedStep: problem.step, selectedField: problem.field, selectedRow: problem.row, rowPalette: null });
  }

  describeProblem(problem, steps) {
    if (problem.kind === 'server') {
      return problem.message;
    }

    const step = steps[problem.step];
    const field = problem.field === null ? null : fieldsOf(step)[problem.field];
    const row = problem.row === null ? null : rowFieldsOf(field)[problem.row];
    const labelOf = (item) => item?.label?.trim() || item?.name?.trim() || t('untitled_field');
    const option = problem.option === null ? null : field?.options?.[problem.option];
    const owner = row ?? field;
    const parameters = {
      step: stepTitle(step) || t('untitled_step'),
      field: labelOf(field),
      owner: owner ? labelOf(owner) : (stepTitle(step) || t('untitled_step')),
      name: problem.name ?? '',
      option: option?.label?.trim() || String(option?.value ?? ''),
    };
    const inGroup = problem.row !== null && ['missing_label', 'duplicate_name'].includes(problem.kind);

    return t(`problems.${problem.kind}${inGroup ? '_in_group' : ''}`, parameters);
  }

  renderLiveForm() {
    const online = toJS(this.props.formInspector?.getValueByPath('/status')) === 'online';
    if (!online || !(this.state.usage?.submissions > 0)) {
      return null;
    }

    return h('p', { role: 'status', style: styles.liveForm }, t('live_form'));
  }

  renderProblems(builder, problems) {
    if (problems.length === 0) {
      return null;
    }

    const open = this.state.problemsOpen;
    const listId = 'fw-builder-problems';

    return h('section', { 'aria-label': t('problems.label'), style: styles.problems },
      h('button', {
        type: 'button',
        'aria-expanded': open,
        'aria-controls': open ? listId : undefined,
        onClick: () => this.setState({ problemsOpen: !open }),
        style: styles.problemsToggle,
      },
      icon('su-exclamation-triangle', styles.warningIcon),
      h('span', null, t('problems.title', { count: problems.length })),
      h('span', { style: styles.problemsHint }, t('problems.hint')),
      icon(open ? 'su-angle-up' : 'su-angle-down', styles.fieldIcon)),
      open ? h('ul', { id: listId, style: styles.problemList }, problems.map((problem, index) => {
        const text = this.describeProblem(problem, builder.steps);
        const server = problem.kind === 'server';

        return h('li', { key: `${problem.kind}-${problem.step}-${problem.field}-${problem.row}-${problem.option}-${index}` },
          problem.step === null
            ? h('span', { style: styles.problemText(server) }, text)
            : h('button', { type: 'button', onClick: () => this.showProblem(problem), style: styles.problemLink(server) }, text));
      })) : null);
  }

  handleAdd = () => {
    this.afterAction('step-settings', t('announce.step_added'));
    this.finish(addStep(this.builder, uuidV7()));
  };

  handleMove(from, to, direction = null) {
    const builder = this.builder;
    const next = moveStep(builder, from, to);
    if (next === builder) {
      return;
    }

    const count = next.steps.length;
    const key = itemKey(next.steps[to], to);
    this.afterAction(
      direction === null ? null : focusId(`step-${moveButtonAfter(direction, to, count)}`, key),
      t('announce.step_moved', { title: stepTitle(next.steps[to]) || t('untitled_step'), position: to + 1, count }),
    );
    this.finish(next);
  }

  handleDeleteConfirm = () => {
    const { deleteIndex } = this.state;
    const builder = this.builder;
    const next = removeStep(builder, deleteIndex);
    const position = positionAfterDelete(deleteIndex, next.steps.length);
    this.afterAction(
      position === null ? 'add-step' : focusId('step', itemKey(next.steps[position], position)),
      t('announce.step_deleted', { title: stepTitle(builder.steps[deleteIndex]) || t('untitled_step') }),
    );
    this.setState({ deleteIndex: null });
    this.finish(next);
  };

  handleDeleteCancel = () => {
    const { deleteIndex } = this.state;
    this.afterAction(focusId('step-delete', itemKey(this.builder.steps[deleteIndex], deleteIndex)));
    this.setState({ deleteIndex: null });
  };

  handleStepChange(key, value) {
    const builder = this.builder;
    this.commit(updateStep(builder, builder.selectedStep, key, value ?? ''));
  }

  handleStepBlur = () => this.props.onFinish?.();

  handleFieldChange = (key, value) => {
    const builder = this.builder;
    const field = fieldsOf(selectedStep(builder))[builder.selectedField];
    this.commit(updateField(builder, builder.selectedField, key, value, !isSaved(this.state.saved, field)));
  };

  handleNameFinish = () => this.props.onFinish?.();

  handleNameDialogConfirm = () => {
    const { nameDialog } = this.state;
    this.setState(({ unlockedNames }) => ({ nameDialog: null, unlockedNames: [...unlockedNames, nameDialog.key] }));
  };

  handleNameDialogCancel = () => this.setState({ nameDialog: null });

  handleStepConditionsChange = (key, value) => {
    const builder = this.builder;
    this.commit(updateStep(builder, builder.selectedStep, key, value));
  };

  handleFieldFinish = (dataPath, schemaPath) => this.props.onFinish?.(dataPath, schemaPath);

  handleFieldDeselect = () => {
    const builder = this.builder;
    this.afterAction(focusId('field', fieldKeyAt(builder.steps, builder.selectedStep, builder.selectedField)));
    this.setState({ selectedField: null, selectedRow: null });
  };

  handleRowFieldChange = (key, value) => {
    const builder = this.builder;
    const group = fieldsOf(selectedStep(builder))[builder.selectedField];
    const follow = !isSaved(this.state.saved, group, rowFieldsOf(group)[builder.selectedRow]);
    this.commit(updateRowField(builder, builder.selectedRow, key, value, follow));
  };

  handleRowDeselect = () => {
    const builder = this.builder;
    this.afterAction(focusId('row', rowKeyAt(builder.steps, builder.selectedStep, builder.selectedField, builder.selectedRow)));
    this.setState({ selectedRow: null });
  };

  handleRowPaletteClose = () => {
    const field = this.state.rowPalette;
    this.afterAction(focusId('add-row', fieldKeyAt(this.builder.steps, this.builder.selectedStep, field)));
    this.setState({ rowPalette: null });
  };

  handleRowTypeSelect(field, type) {
    const title = fieldTypeCatalog(this.props.types).find((candidate) => candidate.key === type)?.title ?? type;
    const next = addRowField(this.groupState(field), type, title);
    this.afterAction(focusId('row', rowKeyAt(next.steps, next.selectedStep, field, next.selectedRow)), t('announce.field_added', { label: title }));
    this.setState({ rowPalette: null });
    this.finishRow(next);
  }

  handleRowMove(field, from, to, direction) {
    const state = this.groupState(field);
    const next = moveRowField(state, from, to);
    if (next === state) {
      return;
    }

    const group = fieldsOf(selectedStep(next))[field];
    const count = rowFieldsOf(group).length;
    this.afterAction(
      focusId(`row-${moveButtonAfter(direction, to, count)}`, rowKeyAt(next.steps, next.selectedStep, field, to)),
      t('announce.field_moved', { label: rowLabelAt(group, to), position: to + 1, count }),
    );
    this.finishRow(next);
  }

  handleRowDuplicate(field, row) {
    const next = duplicateRowField(this.groupState(field), row);
    const group = fieldsOf(selectedStep(next))[field];
    this.afterAction(focusId('row', rowKeyAt(next.steps, next.selectedStep, field, next.selectedRow)), t('announce.field_duplicated', { label: rowLabelAt(group, row) }));
    this.finishRow(next);
  }

  handleRowDeleteConfirm = () => {
    const { deleteRow } = this.state;
    const state = this.groupState(deleteRow.field);
    const label = rowLabelAt(fieldsOf(selectedStep(state))[deleteRow.field], deleteRow.row);
    const next = removeRowField(state, deleteRow.row);
    const remaining = rowFieldsOf(fieldsOf(selectedStep(next))[deleteRow.field]).length;
    const position = positionAfterDelete(deleteRow.row, remaining);
    this.afterAction(
      position === null
        ? focusId('add-row', fieldKeyAt(next.steps, next.selectedStep, deleteRow.field))
        : focusId('row', rowKeyAt(next.steps, next.selectedStep, deleteRow.field, position)),
      t('announce.field_deleted', { label }),
    );
    this.setState({ deleteRow: null });
    this.finishRow(next);
  };

  handleRowDeleteCancel = () => {
    const { deleteRow } = this.state;
    const builder = this.builder;
    this.afterAction(focusId('row-delete', rowKeyAt(builder.steps, builder.selectedStep, deleteRow.field, deleteRow.row)));
    this.setState({ deleteRow: null });
  };

  handlePaletteToggle = () => this.setState(({ paletteOpen }) => ({ paletteOpen: !paletteOpen }));

  handlePaletteClose = () => {
    this.afterAction('add-field');
    this.setState({ paletteOpen: false });
  };

  handleFieldTypeSelect = (type) => {
    const title = fieldTypeCatalog(this.props.types).find((candidate) => candidate.key === type)?.title ?? type;
    const next = addField(this.builder, type, title, uuidV7());
    this.afterAction(focusId('field', fieldKeyAt(next.steps, next.selectedStep, next.selectedField)), t('announce.field_added', { label: title }));
    this.setState({ paletteOpen: false, moveWarning: null });
    this.finish(next);
  };

  // `focus` is the move button used ('up' or 'down'), 'select' for *Move to step*, or null for dragging.
  handleFieldMove(from, to, focus = null) {
    const builder = this.builder;
    const next = moveField(builder, from, to);
    if (next === builder) {
      return;
    }

    const at = { step: next.selectedStep, field: next.selectedField };
    const label = fieldLabelAt(next.steps[at.step], at.field);
    const count = fieldsOf(next.steps[at.step]).length;
    const key = fieldKeyAt(next.steps, at.step, at.field);
    let target = null;
    if (focus === 'select') {
      target = focusId('field', key);
    } else if (focus !== null) {
      target = focusId(`field-${moveButtonAfter(focus, at.field, count)}`, key);
    }
    this.afterAction(target, at.step === from.step
      ? t('announce.field_moved', { label, position: at.field + 1, count })
      : t('announce.field_moved_to_step', { label, step: stepTitle(next.steps[at.step]) || t('untitled_step') }));

    this.finish(next);
    const warnings = moveWarnings(next.steps, at, this.mailSettings, builder.steps[from.step]?.id ?? null);
    const show = warnings.dependents.length > 0 || warnings.sources.length > 0 || warnings.mail;
    this.setState({ moveWarning: show ? { ...warnings, label } : null });
  }

  handleFieldMoveToStep(index, value) {
    if (value !== '') {
      this.handleFieldMove({ step: this.builder.selectedStep, field: index }, { step: Number(value) }, 'select');
    }
  }

  handleFieldDuplicate(index) {
    const builder = this.builder;
    const next = duplicateField(builder, index, uuidV7());
    this.afterAction(
      focusId('field', fieldKeyAt(next.steps, next.selectedStep, next.selectedField)),
      t('announce.field_duplicated', { label: fieldLabelAt(selectedStep(builder), index) }),
    );
    this.finish(next);
  }

  handleFieldDeleteConfirm = () => {
    const { deleteField } = this.state;
    const builder = this.builder;
    const next = removeField(builder, deleteField);
    const position = positionAfterDelete(deleteField, fieldsOf(selectedStep(next)).length);
    this.afterAction(
      position === null ? 'add-field' : focusId('field', fieldKeyAt(next.steps, next.selectedStep, position)),
      t('announce.field_deleted', { label: fieldLabelAt(selectedStep(builder), deleteField) }),
    );
    this.setState({ deleteField: null, moveWarning: null });
    this.finish(next);
  };

  handleFieldDeleteCancel = () => {
    const builder = this.builder;
    this.afterAction(focusId('field-delete', fieldKeyAt(builder.steps, builder.selectedStep, this.state.deleteField)));
    this.setState({ deleteField: null });
  };

  handleWarningDismiss = () => this.setState({ moveWarning: null });

  selectStepAt(index) {
    this.setState({ selectedStep: index, selectedField: null, selectedRow: null, rowPalette: null });
  }

  // Sulu disables the field for users who may view but not edit the form; they browse, nothing changes.
  get readOnly() {
    return Boolean(this.props.disabled);
  }

  dragProps(index) {
    if (this.readOnly) {
      return {};
    }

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
    if (this.readOnly) {
      return {};
    }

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

  // WAI-ARIA tabs: one tab stop; arrow keys, Home and End move between steps and select them.
  handleTabKeyDown = (event) => {
    const { steps, selectedStep: current } = this.builder;
    const count = steps.length;
    const next = { ArrowLeft: current - 1, ArrowRight: current + 1, Home: 0, End: count - 1 }[event.key];
    if (next === undefined || count === 0) {
      return;
    }
    event.preventDefault();
    const index = (next + count) % count;
    this.afterAction(focusId('step', itemKey(steps[index], index)));
    this.selectStepAt(index);
  };

  renderStepTabs(builder, problems) {
    const { statuses } = this.analysisOf(builder.steps);

    return h('div', { className: 'fw-builder-tabbar' },
      h('h3', { id: 'fw-builder-steps', style: styles.visuallyHidden }, t('steps')),
      h('ol', { role: 'tablist', 'aria-labelledby': 'fw-builder-steps', className: 'fw-builder-tabs', onKeyDown: this.handleTabKeyDown },
        builder.steps.map((step, index) => {
          const selected = index === builder.selectedStep;
          const title = stepTitle(step) || t('untitled_step');
          const key = itemKey(step, index);
          let drop;
          if (this.state.fieldDropStep === index) {
            drop = 'field';
          } else if (this.state.dropIndex === index && this.state.dragIndex !== index) {
            drop = 'step';
          }

          return h('li', {
            key,
            role: 'presentation',
            className: 'fw-builder-tab-item',
            'data-selected': selected ? '' : undefined,
            'data-drop': drop,
            ...this.dragProps(index),
          },
          this.readOnly ? null : icon('su-more', styles.dragHandle),
          h('button', {
            type: 'button',
            role: 'tab',
            id: tabId(key),
            'aria-selected': selected,
            'aria-controls': selected ? 'fw-builder-step-panel' : undefined,
            tabIndex: selected ? 0 : -1,
            'data-fw-focus': focusId('step', key),
            title,
            className: 'fw-builder-tab',
            onClick: () => this.selectStepAt(index),
          },
          h('span', { style: styles.stepNumber(selected) }, index + 1),
          h('span', { style: styles.stepTitle }, title),
          this.renderStepConditionIcon(statuses.of(index)),
          this.stepHasError(index, problems)
            ? h('span', { role: 'img', 'aria-label': t('step_has_errors'), title: t('step_has_errors'), style: styles.stepError }, h(Icon, { name: 'su-exclamation-triangle' }))
            : null));
        })),
      this.readOnly ? null : h('span', { className: 'fw-builder-tabbar-add', 'data-fw-focus': 'add-step' },
        h(Button, { skin: 'link', icon: 'su-plus-circle', onClick: this.handleAdd }, t('add_step'))),
    );
  }

  renderStepHeader(builder) {
    const index = builder.selectedStep;
    const step = selectedStep(builder);
    const count = builder.steps.length;
    const title = stepTitle(step) || t('untitled_step');
    const key = itemKey(step, index);
    const selected = builder.selectedField === null;
    const removable = canRemoveStep(builder);

    return h('div', { className: selected ? undefined : 'fw-builder-item', style: styles.stepHeader(selected) },
      h('button', {
        type: 'button',
        'aria-current': selected ? 'true' : undefined,
        'data-fw-focus': focusId('step-header', key),
        title,
        onClick: () => this.selectStepAt(index),
        style: styles.stepHeaderButton,
      },
      h('span', { style: styles.eyebrow }, t('step_of', { number: index + 1, count })),
      h('span', { style: styles.stepHeaderTitle }, title),
      h('span', { style: styles.stepHeaderHint }, icon('su-cog'), t('step_settings')),
      this.renderConditionBadge(this.analysisOf(builder.steps).statuses.of(index))),
      this.readOnly ? null : h('span', { style: styles.stepActions },
        iconButton('su-angle-left', t('move_left', { title }), () => this.handleMove(index, index - 1, 'up'), index === 0, focusId('step-up', key)),
        iconButton('su-angle-right', t('move_right', { title }), () => this.handleMove(index, index + 1, 'down'), index === count - 1, focusId('step-down', key)),
        iconButton('su-trash-alt', removable ? t('delete_step', { title }) : t('last_step'), () => this.setState({ deleteIndex: index }), !removable, focusId('step-delete', key))),
    );
  }

  renderSettingsHeader(builder) {
    const step = selectedStep(builder);
    const group = builder.selectedField === null ? null : fieldsOf(step)[builder.selectedField];
    let context = t('settings_of.step', { number: builder.selectedStep + 1 });
    let name = stepTitle(step) || t('untitled_step');
    if (group && builder.selectedRow !== null) {
      context = t('settings_of.row_field', { group: fieldLabelAt(step, builder.selectedField) });
      name = rowLabelAt(group, builder.selectedRow);
    } else if (group) {
      context = t('settings_of.field');
      name = fieldLabelAt(step, builder.selectedField);
    }

    return h('h3', { id: 'fw-builder-settings', style: styles.inspectorHeader },
      h('span', { style: styles.eyebrow }, context),
      h('span', { style: styles.inspectorTitle }, name));
  }

  renderFields(builder) {
    const step = selectedStep(builder);
    const { catalog, statuses } = this.analysisOf(builder.steps);
    const rows = fieldRows(step, catalog);
    if (rows.length === 0) {
      return empty(step ? t('no_fields') : t('no_steps'));
    }

    const last = rows.length - 1;
    const { fieldDrag, fieldDropIndex } = this.state;

    return h('ul', { style: styles.list }, rows.map((row, index) => {
      const selected = index === builder.selectedField;
      const label = row.label || t('untitled_field');
      const dropTarget = fieldDropIndex === index && fieldDrag?.step === builder.selectedStep && fieldDrag.field !== index;
      const move = (to, direction) => this.handleFieldMove({ step: builder.selectedStep, field: index }, { step: builder.selectedStep, field: to }, direction);

      return h('li', { key: row.key, className: 'fw-builder-item', style: styles.fieldItem(selected, dropTarget), ...this.fieldDragProps(index) },
        h('div', { style: styles.fieldRow },
          this.readOnly ? null : icon('su-more', styles.dragHandle),
          h('button', {
            type: 'button',
            'aria-current': selected ? 'true' : undefined,
            'data-fw-focus': focusId('field', row.key),
            title: label,
            onClick: () => this.setState({ selectedField: selected && builder.selectedRow === null ? null : index, selectedRow: null }),
            style: styles.fieldButton,
          },
          icon(row.icon, styles.fieldIcon),
          h('span', { style: styles.fieldText },
            h('span', { style: styles.fieldLabel }, label),
            h('span', { style: styles.fieldType }, row.typeLabel),
            this.renderConditionBadge(statuses.of(builder.selectedStep, index)))),
          this.readOnly ? null : h('span', { style: styles.stepActions },
            iconButton('su-angle-up', t('move_up', { title: label }), () => move(index - 1, 'up'), index === 0, focusId('field-up', row.key)),
            iconButton('su-angle-down', t('move_down', { title: label }), () => move(index + 1, 'down'), index === last, focusId('field-down', row.key)))),
        selected && !this.readOnly ? this.renderFieldActions(builder, index, label, row.key) : null,
        this.renderRowFields(builder, index, label),
      );
    }));
  }

  renderRowFields(builder, fieldIndex, groupLabel) {
    const group = fieldsOf(selectedStep(builder))[fieldIndex];
    if (!rowFieldsSchema(this.props.types, group?.type)) {
      return null;
    }

    const { catalog, statuses } = this.analysisOf(builder.steps);
    const rows = rowFieldRows(group, catalog);
    const last = rows.length - 1;
    const paletteOpen = this.state.rowPalette === fieldIndex;
    const headingId = `fw-builder-row-fields-${fieldIndex}`;
    const groupKey = itemKey(group, fieldIndex);

    return h('div', { role: 'group', 'aria-labelledby': headingId, style: styles.rowGroup },
      h('h4', { id: headingId, style: styles.rowHeading }, t('row_fields', { label: groupLabel })),
      rows.length === 0 ? h('p', { style: styles.rowEmpty }, t('no_row_fields')) : h('ul', { style: styles.rowList }, rows.map((row, rowIndex) => {
        const selected = builder.selectedField === fieldIndex && builder.selectedRow === rowIndex;
        const label = row.label || t('untitled_field');
        const key = `${groupKey}/${row.key}`;

        return h('li', { key: row.key, style: styles.fieldItem(selected, false) },
          h('div', { style: styles.fieldRow },
            h('button', {
              type: 'button',
              'aria-current': selected ? 'true' : undefined,
              'data-fw-focus': focusId('row', key),
              title: label,
              onClick: () => this.setState({ selectedField: fieldIndex, selectedRow: selected ? null : rowIndex }),
              style: styles.fieldButton,
            },
            icon(row.icon, styles.fieldIcon),
            h('span', { style: styles.fieldText },
              h('span', { style: styles.fieldLabel }, label),
              h('span', { style: styles.fieldType }, row.typeLabel),
              this.renderConditionBadge(statuses.of(builder.selectedStep, fieldIndex, rowIndex)))),
            this.readOnly ? null : h('span', { style: styles.stepActions },
              iconButton('su-angle-up', t('move_up', { title: label }), () => this.handleRowMove(fieldIndex, rowIndex, rowIndex - 1, 'up'), rowIndex === 0, focusId('row-up', key)),
              iconButton('su-angle-down', t('move_down', { title: label }), () => this.handleRowMove(fieldIndex, rowIndex, rowIndex + 1, 'down'), rowIndex === last, focusId('row-down', key)))),
          selected && !this.readOnly
            ? h('div', { role: 'toolbar', 'aria-label': t('field_actions', { label }), style: styles.rowToolbar },
              h(Button, { skin: 'link', icon: 'su-copy', onClick: () => this.handleRowDuplicate(fieldIndex, rowIndex) }, t('duplicate_field')),
              focusable(focusId('row-delete', key), h(Button, { skin: 'link', icon: 'su-trash-alt', onClick: () => this.setState({ deleteRow: { field: fieldIndex, row: rowIndex } }) }, t('delete_field'))))
            : null,
        );
      })),
      this.readOnly ? null : focusable(focusId('add-row', groupKey), h(Button, {
        skin: 'link',
        icon: 'su-plus-circle',
        active: paletteOpen,
        showDropdownIcon: true,
        onClick: () => this.setState({ rowPalette: paletteOpen ? null : fieldIndex }),
      }, t('add_row_field'))),
      paletteOpen && !this.readOnly
        ? h(FieldPalette, {
          id: `fw-palette-row-${fieldIndex}`,
          catalog: rowTypeCatalog(catalog, this.props.types, group.type),
          onSelect: (type) => this.handleRowTypeSelect(fieldIndex, type),
          onClose: this.handleRowPaletteClose,
        })
        : null,
    );
  }

  renderFieldActions(builder, index, label, key) {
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
      focusable(focusId('field-delete', key), h(Button, { skin: 'link', icon: 'su-trash-alt', onClick: () => this.setState({ deleteField: index }) }, t('delete_field'))),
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
    if (builder.selectedRow !== null) {
      return this.renderRowFieldSettings(builder);
    }
    if (builder.selectedField !== null) {
      return this.renderFieldSettings(builder);
    }

    const titleError = this.stepTitleHasError(builder.selectedStep);

    return h('div', { 'data-fw-focus': 'step-settings', style: styles.settings }, readOnlyGroup(this.readOnly, h(Form, null,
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
    ), this.renderStepConditions(builder)));
  }

  renderStepConditions(builder) {
    const { data, dataPath, error, formInspector, router, schemaPath, showAllErrors, types } = this.props;
    const schema = types?.step?.form?.conditions;
    if (!schema) {
      return null;
    }

    const index = builder.selectedStep;

    return h('section', { 'aria-labelledby': 'fw-builder-step-visibility', style: styles.settingsGroup },
      h(SectionHeader, { id: 'fw-builder-step-visibility', title: t('settings_group.visibility') }),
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

    const label = status.broken ? t('condition_broken') : translate('yiggle_hive.form.condition.badge');

    return h('span', { role: 'img', 'aria-label': label, title: label, style: status.broken ? styles.stepError : styles.stepBadge },
      h(Icon, { name: status.broken ? 'su-exclamation-triangle' : 'su-eye' }));
  }

  renderConditionBadge(status) {
    if (!status) {
      return null;
    }

    return h('span', { style: styles.badges },
      h(Badge, { tone: status.broken ? 'warning' : 'neutral' },
        icon(status.broken ? 'su-exclamation-triangle' : 'su-eye'),
        status.broken ? t('condition_broken') : translate('yiggle_hive.form.condition.badge')));
  }

  // Orders keep the lines they were placed with, so a price change only reaches new orders.
  priceNotice(type) {
    const orders = this.state.usage?.orders ?? 0;

    return orders > 0 && isPricedType(this.props.types, type) ? t('price_change_notice', { count: orders }) : null;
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
      notice: this.priceNotice(field?.type),
      schema: fieldTypeSchema(types, field?.type),
      schemaPath: `${schemaPath}/types/step/form/fields/types/${field?.type}/form`,
      dataPath: `${dataPath}/${stepIndex}/fields/${fieldIndex}`,
      data,
      error: toJS(error)?.[stepIndex]?.fields?.[fieldIndex],
      formInspector,
      router,
      showAllErrors,
      nameSetting: this.renderNameSetting(field, null, toJS(error)?.[stepIndex]?.fields?.[fieldIndex]?.name, (value) => this.handleFieldChange('name', value)),
      onChange: this.handleFieldChange,
      onFinish: this.handleFieldFinish,
      onBack: this.handleFieldDeselect,
      disabled: this.readOnly,
    });
  }

  renderRowFieldSettings(builder) {
    const { data, dataPath, error, formInspector, router, schemaPath, showAllErrors, types } = this.props;
    const stepIndex = builder.selectedStep;
    const fieldIndex = builder.selectedField;
    const rowIndex = builder.selectedRow;
    const group = fieldsOf(selectedStep(builder))[fieldIndex];
    const rowField = rowFieldsOf(group)[rowIndex];
    const row = rowFieldRows(group, fieldTypeCatalog(types))[rowIndex];

    return h(FieldSettings, {
      key: `${fieldIndex}-${rowIndex}`,
      field: rowField,
      typeLabel: row.typeLabel,
      backLabel: t('back_to_group'),
      notice: this.priceNotice(rowField?.type),
      schema: rowFieldTypeSchema(types, group?.type, rowField?.type),
      schemaPath: `${schemaPath}/types/step/form/fields/types/${group?.type}/form/rowFields/types/${rowField?.type}/form`,
      dataPath: `${dataPath}/${stepIndex}/fields/${fieldIndex}/rowFields/${rowIndex}`,
      data,
      error: toJS(error)?.[stepIndex]?.fields?.[fieldIndex]?.rowFields?.[rowIndex],
      formInspector,
      router,
      showAllErrors,
      nameSetting: this.renderNameSetting(group, rowIndex, toJS(error)?.[stepIndex]?.fields?.[fieldIndex]?.rowFields?.[rowIndex]?.name, (value) => this.handleRowFieldChange('name', value)),
      onChange: this.handleRowFieldChange,
      onFinish: this.handleFieldFinish,
      onBack: this.handleRowDeselect,
      disabled: this.readOnly,
    });
  }

  // A row field has no uuid; it is unlocked by its position in the group, so typing a new name keeps it unlocked.
  renderNameSetting(field, rowIndex, error, onChange) {
    const rowField = rowIndex === null ? null : rowFieldsOf(field)[rowIndex];
    const target = rowField ?? field;
    const key = rowIndex === null ? String(field?.id) : `${field?.id}/${rowIndex}`;
    const locked = isNameLocked(this.state.usage, this.state.saved, field, rowField) && !this.state.unlockedNames.includes(key);

    return h(FieldNameSetting, {
      id: `fw-builder-name-${key}`,
      name: typeof target?.name === 'string' ? target.name : '',
      locked,
      error,
      onChange,
      onFinish: this.handleNameFinish,
      onChangeAnyway: () => this.setState({ nameDialog: { key, row: rowIndex } }),
    });
  }

  renderNameDialog(builder) {
    const { nameDialog, usage } = this.state;
    const step = selectedStep(builder);
    const field = nameDialog === null ? null : (fieldsOf(step)[builder.selectedField] ?? null);
    const row = nameDialog?.row ?? null;
    const label = (row === null ? fieldRows(step, [])[builder.selectedField]?.label : rowFieldRows(field, [])[row]?.label) || t('untitled_field');
    const impact = field === null || row !== null
      ? { dependents: field && row !== null ? rowFieldDeleteImpact(field, row) : [], mails: [], prefill: '' }
      : fieldDeleteImpact(builder.steps, { step: builder.selectedStep, field: builder.selectedField }, this.mailSettings);
    const webhooks = usage?.webhooks ?? 0;
    const list = (labels) => h('ul', { style: styles.dialogList }, labels.map((item) => h('li', { key: item }, item)));

    return h(Dialog, {
      open: field !== null,
      title: t('field_name_dialog_title', { label }),
      confirmText: t('field_name_dialog_confirm'),
      cancelText: translate('sulu_admin.cancel'),
      onConfirm: this.handleNameDialogConfirm,
      onCancel: this.handleNameDialogCancel,
    },
    h('p', null, t('field_name_dialog_text')),
    h('p', null, t('field_name_dialog_submissions', { count: submissionsOf(usage, field?.id) })),
    impact.dependents.length > 0 ? h('div', null, h('p', null, t('field_name_dialog_conditions')), list(impact.dependents)) : null,
    impact.mails.length > 0 ? h('div', null, h('p', null, t('field_name_dialog_mails')), list(impact.mails.map((kind) => t(`mail_kind.${kind}`)))) : null,
    impact.prefill !== '' ? h('p', null, t('field_name_dialog_prefill', { name: impact.prefill })) : null,
    webhooks > 0 ? h('p', null, t('field_name_dialog_webhooks', { count: webhooks })) : null,
    );
  }

  renderRowDeleteDialog(builder) {
    const { deleteRow } = this.state;
    const group = deleteRow === null ? null : fieldsOf(selectedStep(builder))[deleteRow.field];
    const rowField = deleteRow === null ? null : (rowFieldRows(group, [])[deleteRow.row] ?? null);
    const dependents = rowField ? rowFieldDeleteImpact(group, deleteRow.row) : [];

    return h(Dialog, {
      open: rowField !== null,
      title: t('delete_field_dialog_title', { label: rowField?.label || t('untitled_field') }),
      confirmText: translate('sulu_admin.delete'),
      cancelText: translate('sulu_admin.cancel'),
      onConfirm: this.handleRowDeleteConfirm,
      onCancel: this.handleRowDeleteCancel,
    },
    h('p', null, t('delete_row_field_dialog_text')),
    dependents.length > 0
      ? h('div', null, h('p', null, t('delete_field_dialog_conditions')), h('ul', { style: styles.dialogList }, dependents.map((label) => h('li', { key: label }, label))))
      : null,
    );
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
    const problems = this.problemsOf(builder.steps);
    const step = selectedStep(builder);
    const { announcement } = this.state;

    return h('div', { className: 'fw-steps-builder', 'data-hive-screen': 'builder', style: styles.root, ref: (root) => { this.root = root; } },
      h('style', null, builderCss),
      h('div', { role: 'status', style: styles.visuallyHidden }, announcement ? h('span', { key: announcement.id }, announcement.text) : null),
      this.renderLiveForm(),
      this.renderProblems(builder, problems),
      h('div', { className: 'fw-builder-card' },
        this.renderStepTabs(builder, problems),
        step
          ? h('div', { role: 'tabpanel', id: 'fw-builder-step-panel', 'aria-labelledby': tabId(itemKey(step, builder.selectedStep)), className: 'fw-builder-body' },
            h('div', { className: 'fw-builder-structure' },
              this.renderStepHeader(builder),
              h('section', { 'aria-labelledby': 'fw-builder-fields' },
                h('div', { style: styles.header },
                  h('h4', { id: 'fw-builder-fields', style: styles.heading }, t('fields')),
                  this.readOnly ? null : focusable('add-field', h(Button, {
                    skin: 'link',
                    icon: 'su-plus-circle',
                    active: this.state.paletteOpen,
                    showDropdownIcon: true,
                    onClick: this.handlePaletteToggle,
                  }, t('add_field')))),
                this.state.paletteOpen && !this.readOnly
                  ? h(FieldPalette, { id: 'fw-palette', catalog: this.analysisOf(builder.steps).catalog, onSelect: this.handleFieldTypeSelect, onClose: this.handlePaletteClose })
                  : null,
                this.renderMoveWarning(),
                this.renderFields(builder))),
            h('section', { 'aria-labelledby': 'fw-builder-settings', className: 'fw-builder-inspector' },
              h('div', { className: 'fw-builder-inspector-inner' },
                this.renderSettingsHeader(builder),
                this.renderSettings(builder))))
          : empty(t('no_steps'))),
      this.renderDeleteDialog(builder),
      this.renderFieldDeleteDialog(builder),
      this.renderRowDeleteDialog(builder),
      this.renderNameDialog(builder),
    );
  }
}

export default observer(StepsBuilder);
