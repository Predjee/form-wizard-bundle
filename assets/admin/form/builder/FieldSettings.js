import React from 'react';
import { observer } from 'mobx-react';
import { Button } from 'sulu-admin-bundle/components';
import { Renderer } from 'sulu-admin-bundle/containers';
import { translate } from 'sulu-admin-bundle/utils';
import { settingsGroups } from './settingsGroups';
import { SectionHeader } from '../../shared/ui';
import { readOnlyGroup } from './readOnlyGroup';
import { color } from '../../shared/ui/tokens';

const h = React.createElement;
const t = (key, parameters) => translate(`yiggle_hive.form.builder.${key}`, parameters);

const styles = {
  panel: { padding: '8px 16px 16px' },
  back: { margin: '0 0 8px -8px' },
  type: { margin: '0 0 16px', padding: '10px 12px', borderRadius: 3, background: color.surfaceSubtle },
  typeLabel: { display: 'block', color: color.muted, fontSize: 12 },
  typeName: { display: 'block', fontWeight: 700 },
  typeHint: { display: 'block', marginTop: 4, color: color.muted, fontSize: 12 },
  notice: { margin: '0 0 16px', padding: '10px 12px', border: `1px solid ${color.borderStrong}`, borderRadius: 3, background: color.accentWash },
  group: { margin: '0 0 8px', padding: '16px 0 0', border: 0, borderTop: `1px solid ${color.border}` },
};

/**
 * Settings of the selected field, rendered with Sulu's own form fields from the field type's metadata (ADR 014).
 * `schema` is `null` for a field type that is not registered: its settings are shown as kept, not editable.
 * `nameSetting` is the builder's own name setting, shown first under *Advanced*. `notice` is an optional
 * line above the settings, such as the reminder that a price change leaves earlier orders alone.
 */
function FieldSettings({ field, typeLabel, notice = null, backLabel, schema, schemaPath, dataPath, data, error, formInspector, router, showAllErrors, nameSetting, onChange, onFinish, onBack, disabled = false }) {
  const groups = schema ? settingsGroups(schema) : [];

  return h('div', { style: styles.panel },
    h('div', { style: styles.back }, h(Button, { skin: 'link', icon: 'su-angle-left', onClick: onBack }, backLabel ?? t('step_settings'))),
    h('p', { style: styles.type },
      h('span', { style: styles.typeLabel }, t('field_type')),
      h('span', { style: styles.typeName }, typeLabel),
      h('span', { style: styles.typeHint }, schema ? t('field_type_fixed') : t('unknown_field_type'))),
    notice ? h('p', { role: 'status', style: styles.notice }, notice) : null,
    readOnlyGroup(disabled, groups.map((group) => h('section', { key: group.key, 'aria-labelledby': `fw-builder-settings-${group.key}`, style: styles.group },
      h(SectionHeader, { id: `fw-builder-settings-${group.key}`, title: t(`settings_group.${group.key}`) }),
      group.name ? nameSetting : null,
      Object.keys(group.schema).length === 0 ? null : h(Renderer, {
        data,
        dataPath,
        errors: error ?? undefined,
        formInspector,
        onChange,
        onFieldFinish: onFinish,
        onSuccess: undefined,
        router,
        schema: group.schema,
        schemaPath,
        showAllErrors,
        value: field,
      })))),
  );
}

export default observer(FieldSettings);
