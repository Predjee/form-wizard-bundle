import React, { useMemo, useState } from 'react';
import { translate } from 'sulu-admin-bundle/utils';
import { Block, Button, StatusBadge } from '../../shared/ui';
import { actionDialog, hasActionDialog } from './actionDialogs';
import { allowedActions, createActionRunner, isAllowedEndpoint } from './sectionActions';
import { answerRows, renderableSections } from './sectionRules';

const h = React.createElement;
const t = (key, parameters) => translate(`yiggle_hive.submission.inbox.detail.${key}`, parameters);

const NOTICE_TONES = ['info', 'pending', 'problem'];

const formatTime = (value) =>
  new Date(value).toLocaleString(undefined, { day: '2-digit', month: '2-digit', year: 'numeric', hour: '2-digit', minute: '2-digit' });

function AmountRow({ label, detail = null, amount }) {
  const details = (Array.isArray(detail) ? detail : [detail]).filter(Boolean);

  return h('div', { className: 'hive-amounts__row' },
    h('dt', null, label, ...details.map((text, index) => h('span', { key: index, className: 'hive-amounts__detail' }, text))),
    h('dd', null, amount),
  );
}

function Notice({ section, actions }) {
  const tone = NOTICE_TONES.includes(section.tone) ? section.tone : 'info';

  return h(React.Fragment, null,
    h('p', { role: tone === 'problem' ? 'alert' : 'status', className: `hive-notice hive-notice--${tone}` }, section.text),
    actions,
  );
}

function renderAnswer(answer) {
  const rows = answerRows(answer);
  if (rows === null) {
    return answer.value;
  }
  if (rows.length === 0) {
    return '–';
  }

  return h('ol', { className: 'hive-entries' },
    ...rows.map((fields, rowIndex) =>
      h('li', { key: rowIndex, className: 'hive-entry' },
        h('span', { className: 'hive-entry__number', 'aria-hidden': true }, rowIndex + 1),
        h('dl', null,
          ...fields.flatMap((field, index) => [
            h('dt', { key: `t${index}` }, field.label),
            h('dd', { key: `d${index}` }, field.value),
          ]),
        ),
      ),
    ),
  );
}

// One block for all answers; step titles only tell steps apart when there is more than one.
function Answers({ section, actions }) {
  const titled = section.steps.length > 1;

  return h(Block, { title: t('answers'), wide: true },
    ...section.steps.map((step, stepIndex) => [
      titled ? h('h4', { key: `s${stepIndex}`, className: 'hive-answers__step' }, step.title) : null,
      h('dl', { key: `l${stepIndex}`, className: 'hive-answers' },
        ...step.answers.flatMap((answer, index) => {
          const wide = answerRows(answer) !== null ? 'hive-answers__wide' : undefined;

          return [
            h('dt', { key: `t${index}`, className: wide }, answer.label),
            h('dd', { key: `d${index}`, className: wide }, renderAnswer(answer)),
          ];
        }),
      ),
    ]).flat(),
    actions,
  );
}

function Money({ section, actions }) {
  return h(Block, { title: t('payment'), aside: section.status ? h(StatusBadge, { kind: 'payment', status: section.status }) : null },
    h('dl', { className: 'hive-amounts' },
      ...section.lines.map((line, index) =>
        h(AmountRow, {
          key: `l${index}`,
          label: line.label,
          detail: [line.unitPrice ? t('quantity', { quantity: line.quantity, price: line.unitPrice }) : null, line.refunded ?? null],
          amount: line.amount,
        }),
      ),
      ...(section.discounts ?? []).map((discount, index) => h(AmountRow, { key: `d${index}`, label: discount.label, amount: discount.amount })),
      section.subtotal ? h(AmountRow, { key: 'subtotal', label: section.subtotalLabel, amount: section.subtotal }) : null,
      ...(section.vat ?? []).map((vat, index) => h(AmountRow, { key: `v${index}`, label: vat.label, amount: vat.amount })),
      h('div', { key: 'total', className: 'hive-amounts__row hive-amounts__total' }, h('dt', null, t('total')), h('dd', null, section.total)),
      section.refunded ? h(AmountRow, { key: 'refunded', label: t('refunded'), amount: section.refunded }) : null,
    ),
    section.note ? h('p', { className: 'hive-footnote' }, section.note) : null,
    section.method ? h('p', { className: 'hive-footnote' }, section.method) : null,
    section.refundHint ? h('p', { className: 'hive-footnote' }, section.refundHint) : null,
    actions,
  );
}

function Documents({ section, actions }) {
  return h(Block, { title: t('documents') },
    section.items.length === 0
      ? h('p', { className: 'hive-footnote' }, t('documents_empty'))
      : h('ul', { className: 'hive-documents' },
        ...section.items.map((item, index) =>
          h('li', { key: index },
            h('span', null, item.label),
            isAllowedEndpoint(item.href) ? h('a', { href: item.href, download: '' }, t('download')) : null,
          ),
        ),
      ),
    actions,
  );
}

function History({ section, actions }) {
  return h(Block, { title: t('timeline') },
    h('ol', { className: 'hive-timeline' },
      ...section.events.map((event, index) =>
        h('li', { key: index }, event.label, h('time', { dateTime: event.at }, formatTime(event.at))),
      ),
    ),
    actions,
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

  return h('div', { className: 'hive-section-actions' },
    ...actions.map((action) =>
      h(Button, {
        key: action.key,
        small: true,
        'aria-busy': state.running === action.key ? 'true' : undefined,
        disabled: state.running !== null || dialog !== null,
        onClick: () => (action.dialog ? setDialog(action) : runner.run(action).then((done) => done && onDone?.())),
      }, action.label),
    ),
    state.error ? h('p', { role: 'alert' }, state.error) : null,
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

/**
 * The typed sections of one submission as blocks, in the order the server decided; `beforeHistory` (the pane's own
 * note) goes before the history, or last when there is none.
 */
export default function PaneSections({ sections, post, onDone, beforeHistory = null }) {
  const renderable = renderableSections(sections);
  const blocks = renderable.map(({ key, section }) =>
    h(renderers[section.type], {
      key,
      section,
      actions: post ? h(SectionActions, { section, post, onDone }) : null,
    }));
  const historyAt = renderable.findIndex(({ section }) => section.type === 'history');
  blocks.splice(historyAt === -1 ? blocks.length : historyAt, 0, beforeHistory);

  return h(React.Fragment, null, ...blocks);
}
