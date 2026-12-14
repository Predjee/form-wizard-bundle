import React, { useEffect, useState } from 'react';
import { DatePicker } from 'sulu-admin-bundle/components';
import { translate } from 'sulu-admin-bundle/utils';
import ConsequenceDialog from '../../shared/ui/ConsequenceDialog';
import SwitchRow from '../../shared/ui/SwitchRow';
import { color, fontSize, space } from '../../shared/ui/tokens';
import { loadOfflinePaymentOptions, postOfflinePayment } from './offlinePaymentRequests';
import { dateOfDay, isoDay, isReceivableDay } from './receivedDay';

const h = React.createElement;
const t = (key, parameters) => translate(`yiggle_hive.commerce.offline_payment.dialog.${key}`, parameters);

const styles = {
  label: { display: 'grid', gap: space.xs, fontSize: fontSize.body, fontWeight: 600 },
  status: { margin: `${space.m}px 0 0`, color: color.muted, fontSize: fontSize.body },
  problem: { margin: `${space.m}px 0 0`, color: color.bad, fontSize: fontSize.body },
  invoice: { marginTop: space.l },
};

let dialogs = 0;

/**
 * *Mark as paid…* in the inbox pane: the day the money came in (today unless changed) and, when paying makes an
 * invoice, whether the confirmation with the invoice goes to the customer again.
 */
export default function OfflinePaymentDialog({ endpoint, onClose, onDone }) {
  const [name] = useState(() => {
    dialogs += 1;
    return `hive-offline-payment-${dialogs}`;
  });
  const [options, setOptions] = useState(null);
  const [loadFailed, setLoadFailed] = useState(false);
  const [day, setDay] = useState('');
  const [sendInvoice, setSendInvoice] = useState(true);
  const [errorText, setErrorText] = useState(t('error'));

  useEffect(() => {
    let current = true;
    loadOfflinePaymentOptions(endpoint).then(
      (data) => {
        if (current) {
          setOptions(data);
          setDay(data.today);
        }
      },
      () => current && setLoadFailed(true),
    );

    return () => {
      current = false;
    };
  }, [endpoint]);

  const invoice = options?.consequences?.invoice === true;
  const valid = options !== null && isReceivableDay(day, options.placedOn, options.today);

  const confirm = () => postOfflinePayment(endpoint, day, invoice && sendInvoice).then(
    (result) => onDone(result?.message ?? null),
    (error) => {
      setErrorText(error.message || t('error'));
      throw error;
    },
  );

  let body;
  if (loadFailed) {
    body = h('p', { role: 'alert', style: styles.problem }, t('load_error'));
  } else if (options === null) {
    body = h('p', { role: 'status', style: styles.status }, t('loading'));
  } else {
    body = h(React.Fragment, null,
      h('label', { style: styles.label }, t('received_on'),
        h(DatePicker, {
          value: day === '' ? null : dateOfDay(day),
          valid,
          onChange: (date) => setDay(date ? isoDay(date) : ''),
        })),
      valid ? null : h('p', { role: 'alert', style: styles.problem }, t('wrong_day')),
      invoice
        ? h('div', { style: styles.invoice },
          h(SwitchRow, { id: `${name}-invoice`, label: t('send_invoice'), checked: sendInvoice, onChange: setSendInvoice }))
        : null,
    );
  }

  const consequences = [
    t('paid'),
    ...(invoice ? [t('invoice')] : []),
    ...(invoice && sendInvoice ? [t('invoice_mail')] : []),
    ...(invoice ? [] : [t('undo_possible')]),
  ];

  return h(ConsequenceDialog, {
    open: true,
    title: t('title'),
    consequences,
    irreversibleText: invoice ? t('irreversible') : null,
    action: t('confirm'),
    amount: options ? { amount: options.amount, currency: options.currency, locale: options.locale } : null,
    cancelText: t('cancel'),
    errorText,
    confirmDisabled: !valid,
    onConfirm: confirm,
    onCancel: onClose,
  }, body);
}
