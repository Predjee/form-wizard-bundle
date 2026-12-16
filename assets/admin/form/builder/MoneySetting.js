import React from 'react';
import { observer } from 'mobx-react';
import { MoneyInput } from '../../shared/ui';
import { parseAmount } from '../../shared/ui/money';

function MoneySetting({ dataPath, disabled, error, onChange, onFinish, schemaOptions, value }) {
  return React.createElement(MoneyInput, {
    id: dataPath,
    value: typeof value === 'number' ? value : parseAmount(value) ?? undefined,
    currency: schemaOptions?.currency?.value,
    locale: schemaOptions?.locale?.value,
    invalid: !!error,
    disabled: !!disabled,
    onChange,
    onBlur: onFinish,
  });
}

export default observer(MoneySetting);
