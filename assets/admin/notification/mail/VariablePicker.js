import React from 'react';
import { toJS } from 'mobx';
import { observer } from 'mobx-react';
import { translate } from 'sulu-admin-bundle/utils';
import { Button, Popover } from '../../shared/ui';
import { generalVariables, groupedVariables, mailVariables } from './mailVariables';

const h = React.createElement;
const t = (key) => translate(`yiggle_hive.form.mail_variables.${key}`);
const MAX_LABEL = 90;

const shortLabel = (label) => (label.length > MAX_LABEL ? `${label.slice(0, MAX_LABEL - 1)}…` : label);

class VariablePicker extends React.Component {
  render() {
    const { blocks = false, formInspector, onInsert } = this.props;
    const labels = {
      step: translate('yiggle_hive.form.condition.step'),
      general: Object.fromEntries(generalVariables(toJS(formInspector.getValueByPath('/mailVariables'))).map((name) => [name, t(name)])),
      group: Object.fromEntries(['repeat', 'list', 'count', 'all', 'in_block'].map((name) => [name, t(`group_${name}`)])),
    };
    const groups = groupedVariables(mailVariables(toJS(formInspector.getValueByPath('/steps')) ?? [], labels, blocks), t('group_general'));

    return h(Popover, { label: t('insert'), icon: 'plus', menu: true }, ({ close }) => groups.flatMap((group) => [
      h('p', { key: `group:${group.title}`, className: 'yh-menu__group', 'aria-hidden': 'true' }, group.title),
      ...group.variables.map((variable) => h(Button, {
        key: `${variable.inBlock ? 'row:' : ''}${variable.token}`,
        variant: 'ghost',
        small: true,
        'aria-label': `${group.title}: ${variable.label}`,
        onClick: () => {
          close(false);
          onInsert(variable.token);
        },
      }, shortLabel(variable.label))),
    ]));
  }
}

export default observer(VariablePicker);
