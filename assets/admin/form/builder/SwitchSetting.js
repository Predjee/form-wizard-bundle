import React from 'react';
import { observer } from 'mobx-react';
import { SwitchRow } from '../../shared/ui';

/**
 * A yes/no setting of a field in the builder's settings panel, in place of Sulu's checkbox: a switch on a sunk row,
 * labelled with the checkbox's own label. Honours the checkbox's `default_value` the way Sulu's does.
 */
class SwitchSetting extends React.Component {
  constructor(props) {
    super(props);
    const defaultValue = props.schemaOptions?.default_value?.value;
    if (typeof defaultValue === 'boolean' && props.value === undefined) {
      props.onChange(defaultValue, { isDefaultValue: true });
    }
  }

  handleChange = (checked) => {
    this.props.onChange(checked);
    this.props.onFinish();
  };

  render() {
    const { dataPath, disabled, label, schemaOptions, value } = this.props;

    return React.createElement(SwitchRow, {
      id: dataPath,
      label: schemaOptions?.label?.title ?? label,
      checked: !!value,
      disabled: !!disabled,
      onChange: this.handleChange,
    });
  }
}

export default observer(SwitchSetting);
