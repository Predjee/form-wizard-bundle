import React, { useCallback, useEffect, useRef, useState } from 'react';
import { Button, Checkbox, Loader } from 'sulu-admin-bundle/components';
import TextArea from 'sulu-admin-bundle/components/TextArea';
import snackbarStore from 'sulu-admin-bundle/stores/snackbarStore';
import { translate } from 'sulu-admin-bundle/utils';
import { color, fontSize, space } from '../shared/ui';
import { loadSubmission, postAction, resendConfirmation, updateSubmission } from './inbox/inboxRequests';
import CancelDialog from './inbox/CancelDialog';
import PaneSections from './sections/PaneSections';

const h = React.createElement;
const t = (key) => translate(`yiggle_hive.submission.inbox.detail.${key}`);

const styles = {
  body: { display: 'grid', gap: 28 },
  header: { display: 'grid', gap: space.m, paddingBottom: space.l, borderBottom: `1px solid ${color.border}` },
  meta: { display: 'flex', flexWrap: 'wrap', gap: 24, color: color.text },
  actions: { display: 'flex', flexWrap: 'wrap', alignItems: 'center', gap: space.m },
  spacer: { flex: '1 1 auto' },
  handled: { display: 'grid', gap: space.xs },
  hint: { color: color.muted, fontSize: fontSize.small },
  noteLabel: { display: 'block', marginBottom: 6, fontSize: fontSize.body },
  save: { marginTop: space.s },
  error: { color: color.error },
};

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

  // `busy` blocks a second click before the request returns; the buttons show it as loading.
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
    return h('p', { style: styles.error, role: 'alert' }, t('error'));
  }
  if (!detail) {
    return h(Loader);
  }

  const noteId = `hive-internal-note-${id}`;

  return h(
    'div',
    { style: styles.body },
    h('header', { style: styles.header },
      h('div', { style: styles.meta },
        h('span', null, `${t('reference')}: `, h('strong', null, detail.reference)),
        h('span', null, `${t('status')}: `, h('strong', null, detail.status)),
      ),
      h('div', { style: styles.actions },
        detail.followUp === true
          ? h('div', { style: styles.handled },
            h(Checkbox, {
              checked: Boolean(detail.handled),
              disabled: !editable || busy !== null,
              onChange: toggleHandled,
            }, t('handled')),
            h('span', { style: styles.hint }, t('handled_hint')),
          )
          : null,
        h('span', { style: styles.spacer }),
        editable
          ? h(Button, { skin: 'secondary', icon: 'su-envelope', loading: busy === 'resend', disabled: busy !== null, onClick: resend }, translate('yiggle_hive.submission.inbox.resend.button'))
          : null,
        editable && detail.cancellable === true
          ? h(Button, { skin: 'secondary', icon: 'su-ban', disabled: busy !== null, onClick: () => setCancelOpen(true) }, t('cancel'))
          : null,
        deletable
          ? h(Button, { skin: 'secondary', icon: 'su-trash-alt', disabled: busy !== null, onClick: onDelete }, t('delete'))
          : null,
      ),
      h('div', null,
        h('label', { htmlFor: noteId, style: styles.noteLabel }, t('internal_note')),
        h(TextArea, { id: noteId, disabled: !editable, maxCharacters: 10000, onChange: (value) => setNote(value || ''), value: note }),
        editable && note !== (detail.internalNote || '')
          ? h('div', { style: styles.save }, h(Button, { skin: 'primary', loading: busy === 'save', disabled: busy !== null, onClick: saveNote }, translate('sulu_admin.save')))
          : null,
      ),
    ),
    h(PaneSections, { sections: detail.sections, post: postAction, onDone: actionDone }),
    cancelOpen
      ? h(CancelDialog, {
        id,
        name: name ?? '',
        onClose: () => setCancelOpen(false),
        onDone: (message) => {
          setCancelOpen(false);
          actionDone(message);
        },
      })
      : null,
  );
}
