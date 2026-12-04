import React from 'react';
import { observer } from 'mobx-react';
import { translate } from 'sulu-admin-bundle/utils';
import { color, fontSize } from '../shared/ui/tokens';
import { invoiceNumber } from './invoiceNumber';

const styles = {
  preview: { margin: 0, color: color.text, fontSize: fontSize.body },
  number: { fontVariantNumeric: 'tabular-nums', fontWeight: 600 },
};

// "Your next invoice: 2027-00001", following the format fields as they are typed. Stores no value.
function InvoiceNumberPreviewField({ formInspector }) {
  const value = (path) => formInspector?.getValueByPath(`/${path}`);
  const number = invoiceNumber(
    {
      prefix: value('invoicePrefix') ?? '',
      withYear: value('invoiceNumberWithYear') === true,
      digits: value('invoiceNumberDigits'),
    },
    1,
    new Date().getFullYear(),
  );

  return React.createElement(
    'p',
    { style: styles.preview, 'aria-live': 'polite' },
    number === null
      ? translate('yiggle_form_wizard.commerce.shop_settings.invoices.preview_invalid')
      : [
        translate('yiggle_form_wizard.commerce.shop_settings.invoices.preview'),
        ' ',
        React.createElement('span', { key: 'number', style: styles.number }, number),
      ],
  );
}

export default observer(InvoiceNumberPreviewField);
