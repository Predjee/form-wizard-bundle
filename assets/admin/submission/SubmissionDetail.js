import React, { useEffect, useState } from 'react';
import { Button, Checkbox, Loader } from 'sulu-admin-bundle/components';
import TextArea from 'sulu-admin-bundle/components/TextArea';
import { translate } from 'sulu-admin-bundle/utils';
import { color, fontSize, space } from '../shared/ui';
import PaneSections from './sections/PaneSections';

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
  meta: { display: 'flex', flexWrap: 'wrap', gap: 24, color: color.text },
  error: { color: color.error },
  save: { marginTop: space.m },
};

function Section({ title, children }) {
  return h('section', null, h('h3', { style: styles.heading }, title), children);
}

/** Everything about one person in the inbox pane: the sections from the server, then handling. */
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

  if (!detail) {
    return h(Loader);
  }

  return h(
    'div',
    { style: styles.body },
    h('div', { style: styles.meta },
      h('span', null, `${t('reference')}: `, h('strong', null, detail.reference)),
      h('span', null, `${t('status')}: `, h('strong', null, detail.status)),
    ),
    h(PaneSections, { sections: detail.sections }),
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
