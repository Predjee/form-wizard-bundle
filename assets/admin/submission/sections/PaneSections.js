import React, { useMemo, useState } from 'react';
import { Button } from 'sulu-admin-bundle/components';
import { translate } from 'sulu-admin-bundle/utils';
import { StatusBadge, color, fontSize, radius, space } from '../../shared/ui';
import { actionDialog, hasActionDialog } from './actionDialogs';
import { allowedActions, createActionRunner, isAllowedEndpoint } from './sectionActions';
import { answerRows, renderableSections } from './sectionRules';

const h = React.createElement;
const t = (key, parameters) => translate(`yiggle_hive.submission.inbox.detail.${key}`, parameters);

const styles = {
  heading: { fontSize: fontSize.small, fontWeight: 700, textTransform: 'uppercase', letterSpacing: '0.04em', color: color.muted, margin: `0 0 ${space.s}px` },
  headingRow: { display: 'flex', alignItems: 'center', justifyContent: 'space-between', gap: space.m, marginBottom: space.s },
  list: { display: 'grid', gridTemplateColumns: 'minmax(120px, 35%) 1fr', gap: `${space.xs}px ${space.l}px`, margin: 0 },
  term: { color: color.muted },
  value: { margin: 0, whiteSpace: 'pre-wrap', overflowWrap: 'anywhere' },
  wide: { gridColumn: '1 / -1' },
  entries: { listStyle: 'none', margin: 0, padding: 0, display: 'grid', gap: space.s },
  entry: { display: 'grid', gridTemplateColumns: 'auto 1fr', gap: space.m, alignItems: 'start', padding: `${space.s}px ${space.m}px`, border: `1px solid ${color.border}`, borderRadius: radius.control, background: color.surfaceSubtle },
  entryNumber: { minWidth: '1.5em', color: color.muted, fontWeight: 700, fontVariantNumeric: 'tabular-nums' },
  entryList: { display: 'grid', gridTemplateColumns: 'minmax(90px, 40%) 1fr', gap: `${space.xs}px ${space.m}px`, margin: 0 },
  amounts: { margin: 0 },
  row: { display: 'flex', justifyContent: 'space-between', alignItems: 'baseline', gap: space.l, padding: `${space.xs}px 0`, borderBottom: `1px solid ${color.border}` },
  rowLabel: { margin: 0, overflowWrap: 'anywhere' },
  amount: { margin: 0, fontVariantNumeric: 'tabular-nums', whiteSpace: 'nowrap' },
  quantity: { display: 'block', color: color.muted, fontSize: fontSize.small },
  minor: { color: color.muted },
  total: { display: 'flex', justifyContent: 'space-between', gap: space.l, paddingTop: space.s, fontWeight: 700 },
  footnote: { margin: `${space.s}px 0 0`, color: color.muted, fontSize: fontSize.small },
  empty: { margin: 0, color: color.muted },
  timeline: { listStyle: 'none', margin: 0, padding: 0, display: 'grid', gap: 6 },
  time: { color: color.muted, fontVariantNumeric: 'tabular-nums', marginRight: space.m },
  plain: { listStyle: 'none', margin: 0, padding: 0, display: 'grid', gap: space.xs },
  document: { display: 'flex', justifyContent: 'space-between', alignItems: 'baseline', gap: space.l, padding: `${space.xs}px 0`, borderBottom: `1px solid ${color.border}` },
  download: { color: color.accentStrong, fontWeight: 700, whiteSpace: 'nowrap' },
  actions: { display: 'flex', flexWrap: 'wrap', gap: space.s, marginTop: -space.m },
  actionError: { flexBasis: '100%', margin: 0, color: color.error },
};

const noticeStyles = {
  info: { border: `1px solid ${color.border}`, background: color.surfaceSubtle, color: color.text },
  pending: { border: `1px solid ${color.warningBorder}`, background: color.warningSurface, color: color.warningText },
  problem: { border: `1px solid ${color.dangerBorder}`, background: color.dangerSurface, color: color.dangerText },
};

const formatTime = (value) =>
  new Date(value).toLocaleString(undefined, { day: '2-digit', month: '2-digit', year: 'numeric', hour: '2-digit', minute: '2-digit' });

function Section({ title, aside = null, children }) {
  return h('section', null,
    aside
      ? h('div', { style: styles.headingRow }, h('h3', { style: { ...styles.heading, margin: 0 } }, title), aside)
      : h('h3', { style: styles.heading }, title),
    children,
  );
}

function AmountRow({ label, detail = null, amount, muted = false }) {
  const details = (Array.isArray(detail) ? detail : [detail]).filter(Boolean);

  return h('div', { style: muted ? { ...styles.row, ...styles.minor } : styles.row },
    h('dt', { style: styles.rowLabel }, label, ...details.map((text, index) => h('span', { key: index, style: styles.quantity }, text))),
    h('dd', { style: styles.amount }, amount),
  );
}

function Notice({ section }) {
  const role = section.tone === 'problem' ? 'alert' : 'status';

  return h('p', { role, style: { ...noticeStyles[section.tone], margin: 0, padding: `${space.s}px ${space.m}px`, borderRadius: radius.control } }, section.text);
}

function renderAnswer(answer) {
  const rows = answerRows(answer);
  if (rows === null) {
    return answer.value;
  }
  if (rows.length === 0) {
    return '–';
  }

  return h('ol', { style: styles.entries },
    ...rows.map((fields, rowIndex) =>
      h('li', { key: rowIndex, style: styles.entry },
        h('span', { style: styles.entryNumber, 'aria-hidden': true }, rowIndex + 1),
        h('dl', { style: styles.entryList },
          ...fields.flatMap((field, index) => [
            h('dt', { key: `t${index}`, style: styles.term }, field.label),
            h('dd', { key: `d${index}`, style: styles.value }, field.value),
          ]),
        ),
      ),
    ),
  );
}

function Answers({ section }) {
  return h(React.Fragment, null,
    ...section.steps.map((step, stepIndex) =>
      h(Section, { key: stepIndex, title: step.title },
        h('dl', { style: styles.list },
          ...step.answers.flatMap((answer, index) => {
            const grouped = answerRows(answer) !== null;

            return [
              h('dt', { key: `t${index}`, style: grouped ? { ...styles.term, ...styles.wide } : styles.term }, answer.label),
              h('dd', { key: `d${index}`, style: grouped ? { ...styles.value, ...styles.wide } : styles.value }, renderAnswer(answer)),
            ];
          }),
        ),
      ),
    ),
  );
}

function Money({ section }) {
  return h(Section, { title: t('payment'), aside: section.status ? h(StatusBadge, { kind: 'payment', status: section.status }) : null },
    h('dl', { style: styles.amounts },
      ...section.lines.map((line, index) =>
        h(AmountRow, {
          key: `l${index}`,
          label: line.label,
          detail: [line.unitPrice ? t('quantity', { quantity: line.quantity, price: line.unitPrice }) : null, line.refunded ?? null],
          amount: line.amount,
        }),
      ),
      ...(section.discounts ?? []).map((discount, index) => h(AmountRow, { key: `d${index}`, label: discount.label, amount: discount.amount })),
      section.subtotal ? h(AmountRow, { key: 'subtotal', label: section.subtotalLabel, amount: section.subtotal, muted: true }) : null,
      ...(section.vat ?? []).map((vat, index) => h(AmountRow, { key: `v${index}`, label: vat.label, amount: vat.amount, muted: true })),
      h('div', { key: 'total', style: styles.total }, h('dt', null, t('total')), h('dd', { style: styles.amount }, section.total)),
      section.refunded ? h(AmountRow, { key: 'refunded', label: t('refunded'), amount: section.refunded, muted: true }) : null,
    ),
    section.note ? h('p', { style: styles.footnote }, section.note) : null,
    section.method ? h('p', { style: styles.footnote }, section.method) : null,
    section.refundHint ? h('p', { style: styles.footnote }, section.refundHint) : null,
  );
}

function Documents({ section }) {
  return h(Section, { title: t('documents') },
    section.items.length === 0
      ? h('p', { style: styles.empty }, t('documents_empty'))
      : h('ul', { style: styles.plain },
        ...section.items.map((item, index) =>
          h('li', { key: index, style: styles.document },
            h('span', null, item.label),
            isAllowedEndpoint(item.href) ? h('a', { href: item.href, download: '', style: styles.download }, t('download')) : null,
          ),
        ),
      ),
  );
}

function History({ section }) {
  return h(Section, { title: t('timeline') },
    h('ol', { style: styles.timeline },
      ...section.events.map((event, index) =>
        h('li', { key: index }, h('time', { dateTime: event.at, style: styles.time }, formatTime(event.at)), event.label),
      ),
    ),
  );
}

// Buttons a section carries (documents, refunds); one runs at a time and its error stays in the section.
// An action with a dialog opens it; the dialog posts and reports back with the server's message.
function SectionActions({ section, post, onDone }) {
  const [state, setState] = useState({ running: null, error: null });
  const [dialog, setDialog] = useState(null);
  const runner = useMemo(() => createActionRunner(post, setState, t('action_error')), [post]);
  const actions = allowedActions(section, hasActionDialog);
  if (actions.length === 0) {
    return null;
  }
  const Dialog = dialog ? actionDialog(dialog.dialog) : null;

  return h('div', { style: styles.actions },
    ...actions.map((action) =>
      h(Button, {
        key: action.key,
        skin: 'secondary',
        loading: state.running === action.key,
        disabled: state.running !== null || dialog !== null,
        onClick: () => (action.dialog ? setDialog(action) : runner.run(action).then((done) => done && onDone?.())),
      }, action.label),
    ),
    state.error ? h('p', { role: 'alert', style: styles.actionError }, state.error) : null,
    Dialog
      ? h(Dialog, {
        endpoint: dialog.endpoint,
        onClose: () => setDialog(null),
        onDone: (message) => {
          setDialog(null);
          onDone?.(message);
        },
      })
      : null,
  );
}

const renderers = { notice: Notice, answers: Answers, money: Money, documents: Documents, history: History };

/** The typed sections of one submission, in the order the server decided; the pane adds nothing of its own. */
export default function PaneSections({ sections, post, onDone }) {
  return h(React.Fragment, null,
    ...renderableSections(sections).flatMap(({ key, section }) => [
      h(renderers[section.type], { key, section }),
      post ? h(SectionActions, { key: `${key}-actions`, section, post, onDone }) : null,
    ]),
  );
}
