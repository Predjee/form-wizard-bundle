import React, { useCallback, useEffect, useRef, useState } from 'react';
import { Loader } from 'sulu-admin-bundle/components';
import snackbarStore from 'sulu-admin-bundle/stores/snackbarStore';
import { translate } from 'sulu-admin-bundle/utils';
import { Avatar, Block, Button, CopyChip, Popover, visuallyHidden } from '../shared/ui';
import CancelDialog from './inbox/CancelDialog';
import RowBadge from './inbox/RowBadge';
import { loadSubmission, postAction, resendConfirmation, updateSubmission } from './inbox/inboxRequests';
import { rowTitle } from './inbox/inboxState';
import PaneSections from './sections/PaneSections';

const h = React.createElement;
const t = (key) => translate(`yiggle_hive.submission.inbox.detail.${key}`);

const NOTE_MAX_LENGTH = 10000;

const notify = (type, text) => snackbarStore.add({ type, text }, 6000);

/**
 * One person in the inbox pane: a header with what the editor can do to them, then the sections from the server.
 * After any action the detail reloads and the list gets the person's new row.
 */
export default function SubmissionDetail({ id, name, editable, deletable, onChanged, onDelete }) {
  const [detail, setDetail] = useState(null);
  const [error, setError] = useState(false);
  const [note, setNote] = useState('');
  const [busy, setBusy] = useState(null);
  const [version, setVersion] = useState(0);
  const [cancelOpen, setCancelOpen] = useState(false);
  const changed = useRef(false);

  useEffect(() => {
    let current = true;
    setError(false);
    loadSubmission(id)
      .then((data) => {
        if (!current) {
          return;
        }
        setDetail(data);
        if (version === 0) {
          setNote(data.internalNote || '');
        }
        if (changed.current) {
          changed.current = false;
          onChanged?.(data.row);
        }
      })
      .catch(() => current && setError(true));

    // A newer selection or reload wins when answers arrive out of order.
    return () => {
      current = false;
    };
  }, [id, version]);

  const refresh = useCallback(() => {
    changed.current = true;
    setVersion((value) => value + 1);
  }, []);

  // A dialog action (the refund) reports the server's message; a plain action only reloads.
  const actionDone = useCallback((message) => {
    if (typeof message === 'string' && message !== '') {
      notify('success', message);
    }
    refresh();
  }, [refresh]);

  // `busy` blocks a second click before the request returns; the buttons stay disabled until then.
  const run = (key, request, onError) => {
    if (busy !== null) {
      return;
    }
    setBusy(key);
    request()
      .then(refresh)
      .catch(onError)
      .finally(() => setBusy(null));
  };

  const toggleHandled = (handled) =>
    run('save', () => updateSubmission(id, { handled, internalNote: detail.internalNote }), () => setError(true));

  const saveNote = () =>
    run('save', () => updateSubmission(id, { internalNote: note }).then((data) => setNote(data.internalNote || '')), () => setError(true));

  const resend = () =>
    run(
      'resend',
      () => resendConfirmation(id).then((data) => notify('success', data?.message || translate('yiggle_hive.submission.inbox.resend.sent_all'))),
      (failure) => notify('error', failure.message || translate('yiggle_hive.submission.inbox.resend.error')),
    );

  if (error) {
    return h('p', { className: 'hive-detail__error', role: 'alert' }, t('error'));
  }
  if (!detail) {
    return h(Loader);
  }

  const noteId = `hive-internal-note-${id}`;
  const title = name || rowTitle(detail.row);
  const followsUp = detail.followUp === true;
  const canCancel = editable && detail.cancellable === true;

  const noteBlock = h(Block, { key: 'note', title: t('note') },
    h('label', { htmlFor: noteId, style: visuallyHidden }, t('internal_note')),
    h('textarea', {
      id: noteId,
      className: 'hive-note',
      value: note,
      maxLength: NOTE_MAX_LENGTH,
      disabled: !editable,
      placeholder: t('note_placeholder'),
      onChange: (event) => setNote(event.target.value),
    }),
    editable && note !== (detail.internalNote || '')
      ? h('div', { className: 'hive-note__save' },
        h(Button, { variant: 'primary', small: true, disabled: busy !== null, 'aria-busy': busy === 'save' ? 'true' : undefined, onClick: saveNote }, translate('sulu_admin.save')))
      : null);

  return h(React.Fragment, null,
    h('header', { className: 'hive-detail__head' },
      h('div', { className: 'hive-detail__who' },
        h(Avatar, { name: title, colorKey: id }),
        h('div', null,
          h('h2', { className: 'hive-detail__name' }, title),
          h('div', { className: 'hive-detail__tags' },
            h(CopyChip, { text: detail.reference }),
            h(RowBadge, { row: detail.row, followUp: followsUp })))),
      h('div', { className: 'hive-detail__actions' },
        followsUp && editable
          ? h(Button, {
            variant: detail.handled ? 'ghost' : 'accent',
            icon: detail.handled ? null : 'check',
            disabled: busy !== null,
            'aria-busy': busy === 'save' ? 'true' : undefined,
            onClick: () => toggleHandled(!detail.handled),
          }, detail.handled ? t('mark_not_handled') : t('handled'))
          : null,
        editable
          ? h(Button, { icon: 'mail', disabled: busy !== null, 'aria-busy': busy === 'resend' ? 'true' : undefined, onClick: resend }, translate('yiggle_hive.submission.inbox.resend.button'))
          : null,
        canCancel || deletable
          ? h(Popover, { label: t('more'), icon: 'more', iconOnly: true, small: false, variant: 'ghost', align: 'end', menu: true }, ({ close }) => [
            canCancel
              ? h(Button, { key: 'cancel', variant: 'ghost', disabled: busy !== null, onClick: () => { close(); setCancelOpen(true); } }, t('cancel'))
              : null,
            deletable
              ? h(Button, { key: 'delete', variant: 'ghost', disabled: busy !== null, onClick: () => { close(); onDelete(); } }, t('delete'))
              : null,
          ])
          : null)),
    h('div', { className: 'hive-detail__blocks' },
      h(PaneSections, { sections: detail.sections, post: postAction, onDone: actionDone, beforeHistory: noteBlock })),
    cancelOpen
      ? h(CancelDialog, {
        id,
        name: title,
        onClose: () => setCancelOpen(false),
        onDone: (message) => {
          setCancelOpen(false);
          actionDone(message);
        },
      })
      : null,
  );
}
