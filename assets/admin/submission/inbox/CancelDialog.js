import React, { useEffect, useState } from 'react';
import { Checkbox } from 'sulu-admin-bundle/components';
import { translate } from 'sulu-admin-bundle/utils';
import { ConsequenceDialog, color, fontSize, space } from '../../shared/ui';
import { loadCancelOptions, postCancel } from './inboxRequests';

const h = React.createElement;
const t = (key, parameters) => translate(`yiggle_hive.submission.inbox.cancel.${key}`, parameters);

const styles = {
  status: { margin: 0, color: color.muted, fontSize: fontSize.body },
  problem: { margin: 0, color: color.error, fontSize: fontSize.body },
  places: { marginBottom: space.s },
};

/**
 * *Cancel registration…* in the inbox pane. The record stays; places go to someone else only when the editor
 * chooses so, and money is never refunded here: a paid registration points to *Refund money…* as the next step.
 */
export default function CancelDialog({ id, name, onClose, onDone }) {
  const [options, setOptions] = useState(null);
  const [loadFailed, setLoadFailed] = useState(false);
  const [releasePlaces, setReleasePlaces] = useState(false);
  const [errorText, setErrorText] = useState(t('error'));

  useEffect(() => {
    let current = true;
    loadCancelOptions(id).then(
      (data) => current && setOptions(data),
      () => current && setLoadFailed(true),
    );

    return () => {
      current = false;
    };
  }, [id]);

  const places = Number.isInteger(options?.places) ? options.places : 0;
  const releasing = releasePlaces && places > 0;

  const confirm = () => postCancel(id, releasing).then(
    (result) => onDone(result?.message ?? null),
    (error) => {
      setErrorText(error.message || t('error'));
      throw error;
    },
  );

  let body = null;
  if (loadFailed) {
    body = h('p', { role: 'alert', style: styles.problem }, t('load_error'));
  } else if (options === null) {
    body = h('p', { role: 'status', style: styles.status }, t('loading'));
  } else if (places > 0) {
    body = h('div', { style: styles.places },
      h(Checkbox, { checked: releasePlaces, onChange: setReleasePlaces }, t('release_places', { count: places })));
  }

  const consequences = options === null ? [] : [
    t('record_stays', { name }),
    ...(places > 0 ? [t(releasing ? 'places_released' : 'places_kept', { count: places })] : []),
    ...(options.waiting ? [t('no_places')] : []),
    ...(options.paid ? [t('no_refund')] : []),
    ...(options.mail ? [t('mail')] : []),
  ];

  return h(ConsequenceDialog, {
    open: true,
    title: t('title'),
    consequences,
    irreversibleText: t('irreversible'),
    action: t('confirm'),
    cancelText: translate('sulu_admin.cancel'),
    errorText,
    confirmDisabled: options === null,
    onConfirm: confirm,
    onCancel: onClose,
  }, body);
}
