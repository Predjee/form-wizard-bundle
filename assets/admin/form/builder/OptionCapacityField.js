import React, { useEffect, useState } from 'react';
import { observer } from 'mobx-react';
import { fieldRegistry } from 'sulu-admin-bundle/containers';
import { translate } from 'sulu-admin-bundle/utils';
import { color, fontSize, space } from '../../shared/ui/tokens';
import { optionPaths, placesOf } from './optionPlaces';

const h = React.createElement;

const styles = {
  places: { margin: `${space.xs}px 0 0`, color: color.muted, fontSize: fontSize.small, fontVariantNumeric: 'tabular-nums' },
};

const MAX_AGE = 30000;
const loaded = new Map();

// One request per form for all its options, reused for half a minute.
function loadPlaces(formId) {
  const cached = loaded.get(formId);
  if (cached && Date.now() - cached.at < MAX_AGE) {
    return cached.promise;
  }
  const promise = fetch(`/admin/api/hive/forms/${encodeURIComponent(formId)}/option-places`, { credentials: 'same-origin', headers: { Accept: 'application/json' } })
    .then((response) => (response.ok ? response.json() : null))
    .catch(() => null);
  loaded.set(formId, { at: Date.now(), promise });

  return promise;
}

/**
 * The places setting of a choice option, with "12 of 50 taken, 3 waiting for payment" below it once the form
 * has registrations. The input itself is Sulu's number field.
 */
function OptionCapacityField(props) {
  const { dataPath, formInspector, value, field, rowField, option } = props;
  const [usage, setUsage] = useState(null);
  const formId = formInspector?.id;
  const paths = optionPaths(dataPath);

  useEffect(() => {
    let current = true;
    if (formId && paths) {
      loadPlaces(formId).then((data) => current && setUsage(data));
    }

    return () => {
      current = false;
    };
  }, [formId, paths?.option]);

  const places = paths && usage
    ? placesOf(usage, field, option, value, rowField)
    : null;
  const NumberField = fieldRegistry.get('number');

  return h(React.Fragment, null,
    h(NumberField, numberFieldProps(props)),
    places ? h('p', { style: styles.places, 'aria-live': 'polite' }, translate('yiggle_hive.form.field.choice.places', places)) : null,
  );
}

const numberFieldProps = ({ field, rowField, option, ...props }) => props;

// Sulu's mobx-react 5 turns an observer function into a class, where hooks fail; this shell reads the form values.
export default observer((props) => {
  const paths = optionPaths(props.dataPath);

  return h(OptionCapacityField, {
    ...props,
    field: paths ? props.formInspector?.getValueByPath(paths.field) : undefined,
    rowField: paths?.rowField ? props.formInspector?.getValueByPath(paths.rowField) ?? null : null,
    option: paths ? props.formInspector?.getValueByPath(paths.option) : undefined,
  });
});
