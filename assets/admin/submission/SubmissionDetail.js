import React, { useEffect, useState } from 'react';
import { Button, Checkbox, Loader } from 'sulu-admin-bundle/components';
import TextArea from 'sulu-admin-bundle/components/TextArea';
import { translate } from 'sulu-admin-bundle/utils';
import { StatusBadge, color, fontSize, space } from '../shared/ui';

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
  body: { display: 'grid', gap: 28 },
  heading: { fontSize: fontSize.small, fontWeight: 700, textTransform: 'uppercase', letterSpacing: '0.04em', color: color.muted, margin: `0 0 ${space.s}px` },
  list: { display: 'grid', gridTemplateColumns: 'minmax(120px, 35%) 1fr', gap: `${space.xs}px ${space.l}px`, margin: 0 },
  term: { color: color.muted },
  value: { margin: 0, whiteSpace: 'pre-wrap', overflowWrap: 'anywhere' },
  row: { display: 'flex', justifyContent: 'space-between', gap: space.l, padding: `${space.xs}px 0`, borderBottom: `1px solid ${color.border}` },
  total: { display: 'flex', justifyContent: 'space-between', gap: space.l, paddingTop: space.s, fontWeight: 700 },
  timeline: { listStyle: 'none', margin: 0, padding: 0, display: 'grid', gap: 6 },
  time: { color: color.muted, fontVariantNumeric: 'tabular-nums', marginRight: space.m },
  meta: { display: 'flex', flexWrap: 'wrap', gap: 24, color: color.text },
  error: { color: color.error },
  save: { marginTop: space.m },
};

const formatTime = (value) =>
  new Date(value).toLocaleString(undefined, { day: '2-digit', month: '2-digit', year: 'numeric', hour: '2-digit', minute: '2-digit' });

function Section({ title, children }) {
  return h('section', null, h('h3', { style: styles.heading }, title), children);
}

/** Everything about one person in the inbox pane: answers, receipt, history and handling. */
export default function SubmissionDetail({ id, editable, onSaved }) {
  const [detail, setDetail] = useState(null);
  const [error, setError] = useState(false);
  const [handled, setHandled] = useState(false);
  const [note, setNote] = useState('');
  const [saving, setSaving] = useState(false);

  useEffect(() => {
    let current = true;
    setDetail(null);
    setError(false);
    request(id)
      .then((data) => {
        if (!current) {
          return;
        }
        setDetail(data);
        setHandled(Boolean(data.handled));
        setNote(data.internalNote || '');
      })
      .catch(() => current && setError(true));

    // A newer selection wins when answers arrive out of order.
    return () => {
      current = false;
    };
  }, [id]);

  const save = () => {
    setSaving(true);
    request(id, { method: 'PUT', body: JSON.stringify({ handled, internalNote: note }) })
      .then((data) => onSaved?.(id, data))
      .catch(() => setError(true))
      .finally(() => setSaving(false));
  };

  if (error) {
    return h('p', { style: styles.error, role: 'alert' }, t('error'));
  }

  const overview = detail?.overview;
  if (!overview) {
    return h(Loader);
  }

  return h(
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
      h('div', { style: { marginTop: space.l } },
        h('label', { htmlFor: `fw-internal-note-${id}`, style: { display: 'block', marginBottom: 6 } }, t('internal_note')),
        h(TextArea, { id: `fw-internal-note-${id}`, disabled: !editable, maxCharacters: 10000, onChange: (value) => setNote(value || ''), value: note }),
      ),
      editable
        ? h('div', { style: styles.save }, h(Button, { skin: 'primary', loading: saving, onClick: save }, translate('sulu_admin.save')))
        : null,
    ),
  );
}
