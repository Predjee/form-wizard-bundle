import React from 'react';
import { toJS } from 'mobx';
import { observer } from 'mobx-react';
import { DropdownButton } from 'sulu-admin-bundle/components';
import { translate } from 'sulu-admin-bundle/utils';
import { GENERAL_VARIABLES, mailVariables } from './mailVariables';

const t = (key) => translate(`yiggle_form_wizard.admin.mail_variables.${key}`);

class VariablePicker extends React.Component {
  render() {
    const { blocks = false, formInspector, onInsert } = this.props;
    const labels = {
      step: translate('yiggle_form_wizard.admin.condition.step'),
      general: Object.fromEntries(GENERAL_VARIABLES.map((name) => [name, t(name)])),
      group: Object.fromEntries(['repeat', 'list', 'count', 'all', 'in_block'].map((name) => [name, t(`group_${name}`)])),
    };
    const variables = mailVariables(toJS(formInspector.getValueByPath('/steps')) ?? [], labels, blocks);

    return React.createElement(
      DropdownButton,
      { icon: 'su-plus', label: t('insert'), skin: 'link' },
      variables.map((variable) =>
        React.createElement(
          DropdownButton.Item,
          { key: `${variable.inBlock ? 'row:' : ''}${variable.token}`, onClick: onInsert, value: variable.token },
          variable.label.length > 90 ? `${variable.label.slice(0, 89)}…` : variable.label,
        ),
      ),
    );
  }
}

export default observer(VariablePicker);
