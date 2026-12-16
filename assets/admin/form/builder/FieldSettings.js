import React from 'react';
import { observer } from 'mobx-react';
import { Renderer } from 'sulu-admin-bundle/containers';
import { translate } from 'sulu-admin-bundle/utils';
import { settingsGroups } from './settingsGroups';
import { Button, Note, SectionHeader } from '../../shared/ui';
import { FieldTile } from './BuilderVisuals';
import { readOnlyGroup } from './readOnlyGroup';

const h = React.createElement;
const t = (key, parameters) => translate(`yiggle_hive.form.builder.${key}`, parameters);

/**
 * Settings of the selected field, rendered with Sulu's own form fields from the field type's metadata, with
 * checkboxes as switches and amounts in the form's `currency`. `schema` is `null` for a field type that is not
 * registered: its settings are shown as kept, not editable. `type` is the row's `{typeLabel, icon, category}`.
 * `nameSetting` is the builder's own name setting, shown first under *Advanced*. `notice` is an optional line above
 * the settings, such as the reminder that a price change leaves earlier orders alone.
 */
function FieldSettings({ field, type, notice = null, backLabel, schema, schemaPath, dataPath, data, error, formInspector, router, showAllErrors, nameSetting, currency, locale, sellsToBusinesses, onChange, onFinish, onBack, disabled = false }) {
  const groups = schema ? settingsGroups(schema, { currency, locale, sellsToBusinesses }) : [];

  return h('div', { className: 'hive-settings' },
    h('div', { className: 'hive-settings__back' }, h(Button, { variant: 'ghost', small: true, icon: 'chevronLeft', onClick: onBack }, backLabel ?? t('step_settings'))),
    h('div', { className: 'hive-settings__type' },
      h(FieldTile, { icon: type.icon, category: type.category }),
      h('p', { className: 'hive-settings__type-text' },
        h('span', { className: 'hive-settings__type-name' }, type.typeLabel),
        h('span', { className: 'hive-settings__type-hint' }, schema ? t('field_type_fixed') : t('unknown_field_type')))),
    notice ? h('div', { role: 'status' }, h(Note, { tone: 'attention' }, notice)) : null,
    readOnlyGroup(disabled, groups.map((group) => h('section', { key: group.key, 'aria-labelledby': `hive-builder-settings-${group.key}`, className: 'hive-settings__group' },
      h(SectionHeader, { id: `hive-builder-settings-${group.key}`, title: t(`settings_group.${group.key}`) }),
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
