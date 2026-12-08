import React from 'react';
import { Button, Form, Input } from 'sulu-admin-bundle/components';
import { translate } from 'sulu-admin-bundle/utils';
import { color } from '../../shared/ui/tokens';

const h = React.createElement;
const t = (key, parameters) => translate(`yiggle_hive.form.builder.${key}`, parameters);

const styles = {
  locked: { display: 'flex', alignItems: 'center', justifyContent: 'space-between', gap: 8, minHeight: 40 },
  value: { padding: '8px 12px', borderRadius: 3, background: color.surfaceSubtle, overflowWrap: 'anywhere' },
};

/**
 * The name of a field under *Advanced*. A stored name is read-only while answers may use it; "Change
 * anyway" asks the builder to show what depends on it first.
 */
export default function FieldNameSetting({ id, name, locked, error, onChange, onFinish, onChangeAnyway }) {
  const description = locked ? t('field_name_locked') : t('field_name_description');

  return h(Form.Field, { id, label: t('field_name'), description, error: error ? t('field_name_invalid') : undefined },
    locked
      ? h('div', { style: styles.locked },
        h('span', { id, style: styles.value }, name),
        h(Button, { skin: 'link', icon: 'su-pen', onClick: onChangeAnyway }, t('field_name_change')))
      : h(Input, { id, value: name, valid: !error, onChange: (value) => onChange(value ?? ''), onBlur: onFinish }));
}
