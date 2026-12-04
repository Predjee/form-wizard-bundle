import React, { useEffect, useState } from 'react';
import { Checkbox, Loader, Overlay } from 'sulu-admin-bundle/components';
import TextArea from 'sulu-admin-bundle/components/TextArea';
import { translate } from 'sulu-admin-bundle/utils';
import { StatusBadge } from '../shared/ui';

const h = React.createElement;
const t = (key) => translate(`yiggle_form_wizard.submission.detail.${key}`);

const url = (id) => `/admin/api/fw/submissions/${encodeURIComponent(id)}`;
const request = (id, options = {}) =>
  fetch(url(id), {
    credentials: 'same-origin',
    headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
    ...options,
  }).then((response) => {
    if (!response.ok) {
      throw new Error(String(response.status));
    }

    return response.json();
  });

const styles = {
  body: { padding: '24px 32px 32px', display: 'grid', gap: 28 },
  heading: { fontSize: 13, fontWeight: 700, textTransform: 'uppercase', letterSpacing: '0.04em', color: '#666', margin: '0 0 10px' },
  list: { display: 'grid', gridTemplateColumns: 'minmax(140px, 35%) 1fr', gap: '6px 16px', margin: 0 },
  term: { color: '#666' },
  value: { margin: 0, whiteSpace: 'pre-wrap', overflowWrap: 'anywhere' },
  row: { display: 'flex', justifyContent: 'space-between', gap: 16, padding: '4px 0', borderBottom: '1px solid #eee' },
  total: { display: 'flex', justifyContent: 'space-between', gap: 16, paddingTop: 8, fontWeight: 700 },
  timeline: { listStyle: 'none', margin: 0, padding: 0, display: 'grid', gap: 6 },
  time: { color: '#666', fontVariantNumeric: 'tabular-nums', marginRight: 12 },
  meta: { display: 'flex', flexWrap: 'wrap', gap: 24, color: '#333' },
  error: { color: '#c0392b' },
};

const formatTime = (value) =>
  new Date(value).toLocaleString(undefined, { day: '2-digit', month: '2-digit', year: 'numeric', hour: '2-digit', minute: '2-digit' });

function Section({ title, children }) {
  return h('section', null, h('h3', { style: styles.heading }, title), children);
}

export default function SubmissionOverlay({ id, editable, onClose, onSaved }) {
  const [detail, setDetail] = useState(null);
  const [error, setError] = useState(false);
  const [handled, setHandled] = useState(false);
  const [note, setNote] = useState('');
  const [saving, setSaving] = useState(false);

  useEffect(() => {
    setDetail(null);
    setError(false);
    if (!id) {
      return;
    }

    request(id)
      .then((data) => {
        setDetail(data);
        setHandled(Boolean(data.handled));
        setNote(data.internalNote || '');
      })
      .catch(() => setError(true));
  }, [id]);

  const save = () => {
    setSaving(true);
    request(id, { method: 'PUT', body: JSON.stringify({ handled, internalNote: note }) })
      .then(() => onSaved())
      .catch(() => setError(true))
      .finally(() => setSaving(false));
  };

  const overview = detail?.overview;
  let content = h(Loader);
  if (error) {
    content = h('p', { style: styles.error, role: 'alert' }, t('error'));
  } else if (overview) {
    content = h(
      'div',
      { style: styles.body },
      h('div', { style: styles.meta },
        h('span', null, `${t('reference')}: `, h('strong', null, overview.reference)),
        h('span', null, `${t('status')}: `, h('strong', null, overview.status)),
        overview.paymentStatus ? h('span', null, `${t('payment_status')}: `, h(StatusBadge, { kind: 'payment', status: overview.paymentStatus })) : null,
        overview.vatNumberPending ? h('strong', null, t('vat_number_pending')) : null,
      ),
      ...overview.steps.map((step) =>
        h(Section, { key: step.title, title: step.title },
          h('dl', { style: styles.list },
            ...step.answers.flatMap((answer, index) => [
              h('dt', { key: `t${index}`, style: styles.term }, answer.label),
              h('dd', { key: `d${index}`, style: styles.value }, answer.value),
            ]),
          ),
        ),
      ),
      overview.receipt && h(Section, { title: t('receipt') },
        ...overview.receipt.lines.map((line, index) =>
          h('div', { key: index, style: styles.row }, h('span', null, line.label), h('span', null, line.amount)),
        ),
        h('div', { style: styles.total }, h('span', null, t('total')), h('span', null, overview.receipt.total)),
      ),
      h(Section, { title: t('timeline') },
        h('ol', { style: styles.timeline },
          ...overview.timeline.map((event, index) =>
            h('li', { key: index }, h('time', { dateTime: event.at, style: styles.time }, formatTime(event.at)), event.label),
          ),
        ),
      ),
      h(Section, { title: t('handling') },
        h(Checkbox, { checked: handled, disabled: !editable, onChange: setHandled }, t('handled')),
        h('div', { style: { marginTop: 16 } },
          h('label', { htmlFor: 'fw-internal-note', style: { display: 'block', marginBottom: 6 } }, t('internal_note')),
          h(TextArea, { id: 'fw-internal-note', disabled: !editable, maxCharacters: 10000, onChange: (value) => setNote(value || ''), value: note }),
        ),
      ),
    );
  }

  return h(Overlay, {
    confirmDisabled: !editable || !overview,
    confirmLoading: saving,
    confirmText: editable ? translate('sulu_admin.save') : translate('sulu_admin.close'),
    onClose,
    onConfirm: editable ? save : onClose,
    open: Boolean(id),
    size: 'large',
    title: t('title'),
  }, content);
}
