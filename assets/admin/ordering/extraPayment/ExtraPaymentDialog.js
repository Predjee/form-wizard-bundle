import React, { useEffect, useState } from 'react';
import { translate } from 'sulu-admin-bundle/utils';
import ConsequenceDialog from '../../shared/ui/ConsequenceDialog';
import { formatMoney } from '../../shared/ui/money';
import { color, fontSize, space } from '../../shared/ui/tokens';
import { newIdempotencyKey } from '../refund/refundSelection';
import { loadExtraPayment, postSendBack } from './extraPaymentRequests';

const h = React.createElement;
const t = (key, parameters) => translate(`yiggle_hive.commerce.extra_payment.dialog.${key}`, parameters);

const styles = {
  status: { margin: `${space.m}px 0 0`, color: color.muted, fontSize: fontSize.body },
  problem: { margin: `${space.m}px 0 0`, color: color.bad, fontSize: fontSize.body },
};

/**
 * Confirms sending an extra payment back in full. Only one idempotency key per dialog is posted, so a retry or a
 * double click sends the money back once.
 */
export default function ExtraPaymentDialog({ endpoint, onClose, onDone }) {
  const [payment, setPayment] = useState(null);
  const [loadFailed, setLoadFailed] = useState(false);
  const [errorText, setErrorText] = useState(t('error'));
  const [idempotencyKey] = useState(() => newIdempotencyKey());

  useEffect(() => {
    let current = true;
    loadExtraPayment(endpoint).then(
      (data) => current && setPayment(data),
      () => current && setLoadFailed(true),
    );

    return () => {
      current = false;
    };
  }, [endpoint]);

  const confirm = () => postSendBack(endpoint, idempotencyKey).then(
    (result) => onDone(result?.message ?? null),
    (error) => {
      setErrorText(error.message || t('error'));
      throw error;
    },
  );

  let body = null;
  if (loadFailed) {
    body = h('p', { role: 'alert', style: styles.problem }, t('load_error'));
  } else if (payment === null) {
    body = h('p', { role: 'status', style: styles.status }, t('loading'));
  }

  const consequences = payment === null ? [] : [
    t('amount_sentence', { amount: formatMoney(payment.amount, payment.currency, payment.locale) }),
    payment.kind === 'paid_after_cancelling' ? t('cancelled_stays') : t('order_stays'),
  ];

  return h(ConsequenceDialog, {
    open: true,
    title: t('title'),
    consequences,
    irreversibleText: t('irreversible'),
    action: t('confirm'),
    amount: payment ? { amount: payment.amount, currency: payment.currency, locale: payment.locale } : null,
    cancelText: t('cancel'),
    errorText,
    confirmDisabled: payment === null,
    onConfirm: confirm,
    onCancel: onClose,
  }, body);
}
