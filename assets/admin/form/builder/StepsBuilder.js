import React from 'react';
import { observer } from 'mobx-react';
import { toJS } from 'mobx';
import { Grid, Icon } from 'sulu-admin-bundle/components';
import { translate } from 'sulu-admin-bundle/utils';
import { fieldRows, fieldTypeTitles, load, selectedStep, selectStep, stepTitle } from './builderState';

const h = React.createElement;
const t = (key) => translate(`yiggle_form_wizard.form.builder.${key}`);

// Sulu's admin palette: borders #e1e1e1, muted text #666, selection #52b6ca, radius 3px.
const styles = {
  column: { border: '1px solid #e1e1e1', borderRadius: 3, background: '#fff', minHeight: 240 },
  heading: {
    margin: 0, padding: '12px 16px', borderBottom: '1px solid #e1e1e1', color: '#666', fontSize: 12, fontWeight: 700,
    letterSpacing: '0.04em', textTransform: 'uppercase',
  },
  list: { listStyle: 'none', margin: 0, padding: 8 },
  stepButton: (selected) => ({
    display: 'flex', gap: 12, alignItems: 'baseline', width: '100%', padding: '8px 12px', border: 0,
    borderLeft: `3px solid ${selected ? '#52b6ca' : 'transparent'}`, borderRadius: 3,
    background: selected ? '#f0f8fa' : 'transparent', font: 'inherit', fontWeight: selected ? 700 : 400,
    textAlign: 'left', cursor: 'pointer',
  }),
  stepNumber: { flex: '0 0 auto', minWidth: 16, color: '#666', fontVariantNumeric: 'tabular-nums' },
  field: { display: 'flex', gap: 12, alignItems: 'center', padding: '8px 12px', borderBottom: '1px solid #f2f2f2' },
  fieldIcon: { flex: '0 0 auto', color: '#666' },
  fieldText: { display: 'flex', flexDirection: 'column', minWidth: 0 },
  fieldLabel: { overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap' },
  fieldType: { color: '#666', fontSize: 12 },
  empty: { margin: 0, padding: '24px 16px', color: '#666', textAlign: 'center' },
  emptyIcon: { display: 'block', marginBottom: 8, fontSize: 20 },
};

const column = (headingId, heading, ...children) =>
  h('section', { 'aria-labelledby': headingId, style: styles.column }, h('h3', { id: headingId, style: styles.heading }, heading), ...children);

const empty = (text, icon) =>
  h('p', { style: styles.empty }, icon ? h(Icon, { name: icon, style: styles.emptyIcon }) : null, text);

/**
 * Visual form builder for the `steps` value (ADR 014). This shell only shows the value; it never changes it.
 */
class StepsBuilder extends React.Component {
  state = { selectedStep: 0 };

  get builder() {
    return selectStep(load(toJS(this.props.value)), this.state.selectedStep);
  }

  handleSelectStep(index) {
    this.setState({ selectedStep: index });
  }

  renderSteps(builder) {
    if (builder.steps.length === 0) {
      return empty(t('no_steps'));
    }

    return h('ol', { style: styles.list }, builder.steps.map((step, index) => {
      const selected = index === builder.selectedStep;

      return h('li', { key: step?.id || `index-${index}` }, h('button', {
        type: 'button',
        'aria-current': selected ? 'step' : undefined,
        onClick: () => this.handleSelectStep(index),
        style: styles.stepButton(selected),
      }, h('span', { style: styles.stepNumber }, index + 1), h('span', null, stepTitle(step) || t('untitled_step'))));
    }));
  }

  renderFields(builder) {
    const step = selectedStep(builder);
    const rows = fieldRows(step, fieldTypeTitles(this.props.types));
    if (rows.length === 0) {
      return empty(step ? t('no_fields') : t('no_steps'));
    }

    return h('ul', { style: styles.list }, rows.map((row) => h('li', { key: row.key, style: styles.field },
      h(Icon, { name: row.icon, style: styles.fieldIcon }),
      h('span', { style: styles.fieldText },
        h('span', { style: styles.fieldLabel }, row.label || t('untitled_field')),
        h('span', { style: styles.fieldType }, row.typeLabel)),
    )));
  }

  render() {
    const builder = this.builder;

    return h(Grid, null,
      h(Grid.Item, { colSpan: 3 }, column('fw-builder-steps', t('steps'), this.renderSteps(builder))),
      h(Grid.Item, { colSpan: 5 }, column('fw-builder-fields', t('fields'), this.renderFields(builder))),
      h(Grid.Item, { colSpan: 4 }, column('fw-builder-settings', t('settings'), empty(t('settings_empty'), 'su-cog'))),
    );
  }
}

export default observer(StepsBuilder);
