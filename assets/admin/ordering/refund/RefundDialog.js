import React, { useEffect, useMemo, useState } from 'react';
import { translate } from 'sulu-admin-bundle/utils';
import ConsequenceDialog from '../../shared/ui/ConsequenceDialog';
import PillChoices from '../../shared/ui/PillChoices';
import SwitchRow from '../../shared/ui/SwitchRow';
import { color, fontSize, radius, space } from '../../shared/ui/tokens';
import { loadRefundOptions, loadRefundPreview, postRefund } from './refundRequests';
import {
  createLatest,
  hasSelection,
  initialSelection,
  Mode,
  newIdempotencyKey,
  previewQuery,
  refundableLines,
  selectedQuantities,
  withQuantity,
} from './refundSelection';

const h = React.createElement;
const t = (key, parameters) => translate(`yiggle_hive.commerce.refund.dialog.${key}`, parameters);

const PREVIEW_DELAY = 200;

const styles = {
  lines: { listStyle: 'none', margin: `${space.m}px 0 0`, padding: 0, display: 'grid', gap: space.s },
  line: {
    display: 'flex',
    alignItems: 'center',
    justifyContent: 'space-between',
    gap: space.m,
    padding: `${space.s}px ${space.m}px`,
    borderRadius: radius.field,
    background: color.canvas,
    fontSize: fontSize.body,
  },
  lineLabel: { fontWeight: 600 },
  left: { display: 'block', color: color.muted, fontSize: fontSize.small },
  quantity: { width: 96, flex: 'none', textAlign: 'right', fontVariantNumeric: 'tabular-nums' },
  status: { margin: `${space.m}px 0 0`, color: color.muted, fontSize: fontSize.body },
  problem: { margin: `${space.m}px 0 0`, color: color.bad, fontSize: fontSize.body },
  places: { marginTop: space.l },
};

function Selection({ name, lines, selection, disabled, onChange }) {
  return h(React.Fragment, null,
    h(PillChoices, {
      name,
      legend: t('what'),
      value: selection.mode,
      disabled,
      choices: [{ value: Mode.ALL, label: t('everything') }, { value: Mode.PART, label: t('part') }],
      onChange: (mode) => onChange({ ...selection, mode }),
    }),
    selection.mode === Mode.PART
      ? h('ul', { style: styles.lines },
        ...lines.map((line) => {
          const id = `${name}-line-${line.key}`;

          return h('li', { key: line.key, style: styles.line },
            h('div', null,
              h('label', { htmlFor: id, style: styles.lineLabel }, line.label),
              h('span', { id: `${id}-left`, style: styles.left }, t('left', { left: line.left, quantity: line.quantity })),
            ),
            h('input', {
              id,
              type: 'number',
              className: 'yh-input',
              style: styles.quantity,
              inputMode: 'numeric',
              min: 0,
              max: line.left,
              step: 1,
              value: selection.quantities[line.key] ?? 0,
              disabled,
              'aria-describedby': `${id}-left`,
              onChange: (event) => onChange(withQuantity(selection, line, event.target.value)),
            }),
          );
        }),
      )
      : null,
  );
}

let dialogs = 0;

/**
 * *Refund money…* in the inbox pane: everything that is left or part of it, with the amount the server works out for
 * the selection, then ConsequenceDialog. Only the selection and one idempotency key per dialog are posted.
 */
export default function RefundDialog({ endpoint, onClose, onDone }) {
  const [name] = useState(() => {
    dialogs += 1;
    return `hive-refund-${dialogs}`;
  });
  const [key] = useState(() => newIdempotencyKey());
  const latest = useMemo(createLatest, []);
  const [options, setOptions] = useState(null);
  const [loadFailed, setLoadFailed] = useState(false);
  const [selection, setSelection] = useState(initialSelection);
  const [preview, setPreview] = useState({ state: 'idle', data: null, message: null });
  const [attempted, setAttempted] = useState(false);
  const [errorText, setErrorText] = useState(t('error'));
  const [releasePlaces, setReleasePlaces] = useState(false);

  useEffect(() => {
    let current = true;
    loadRefundOptions(endpoint).then(
      (data) => current && setOptions(data),
      () => current && setLoadFailed(true),
    );

    return () => {
      current = false;
    };
  }, [endpoint]);

  const lines = useMemo(() => refundableLines(options), [options]);
  const quantities = useMemo(() => selectedQuantities(selection, lines), [selection, lines]);
  const query = previewQuery(quantities);
  const selected = options !== null && hasSelection(selection, lines);

  useEffect(() => {
    if (!selected) {
      latest.next();
      setPreview({ state: 'idle', data: null, message: null });
      return undefined;
    }
    const ticket = latest.next();
    setPreview((previous) => ({ ...previous, state: 'loading', message: null }));
    const timer = setTimeout(() => {
      loadRefundPreview(endpoint, query).then(
        (data) => latest.isLatest(ticket) && setPreview({ state: 'ready', data, message: null }),
        (error) => latest.isLatest(ticket) && setPreview({ state: 'failed', data: null, message: error.message || t('load_error') }),
      );
    }, PREVIEW_DELAY);

    return () => clearTimeout(timer);
  }, [endpoint, query, selected]);

  const ready = preview.state === 'ready' && preview.data !== null;
  const places = Number.isInteger(options?.places) ? options.places : 0;
  const releasing = releasePlaces && places > 0;

  const confirm = () => {
    setAttempted(true);

    return postRefund(endpoint, quantities, key, releasing).then(
      (result) => onDone(result?.message ?? null),
      (error) => {
        setErrorText(error.message || t('error'));
        throw error;
      },
    );
  };

  let body;
  if (loadFailed) {
    body = h('p', { role: 'alert', style: styles.problem }, t('load_error'));
  } else if (options === null) {
    body = h('p', { role: 'status', style: styles.status }, t('calculating'));
  } else {
    body = h(React.Fragment, null,
      // A retry after a failure must post what the first attempt posted, under the same key.
      h('fieldset', { disabled: attempted, style: { margin: 0, padding: 0, border: 0, minWidth: 0 } },
        h(Selection, { name, lines, selection, disabled: attempted, onChange: setSelection }),
        places > 0
          ? h('div', { style: styles.places },
            h(SwitchRow, { id: `${name}-places`, label: t('release_places', { count: places }), checked: releasePlaces, disabled: attempted, onChange: setReleasePlaces }),
          )
          : null,
      ),
      !selected ? h('p', { role: 'status', style: styles.status }, translate('yiggle_hive.commerce.refund.errors.nothing_selected')) : null,
      preview.state === 'failed' ? h('p', { role: 'alert', style: styles.problem }, preview.message) : null,
    );
  }

  const consequences = [
    ready ? preview.data.sentence : t('calculating'),
    ...(options?.consequences?.creditNote ? [t('credit_note')] : []),
    ...(options?.consequences?.mail ? [t('mail')] : []),
    ...(releasing ? [t('places_released', { count: places })] : []),
  ];

  return h(ConsequenceDialog, {
    open: true,
    title: t('title'),
    consequences: selected ? consequences : consequences.slice(1),
    irreversibleText: t('irreversible'),
    action: t('confirm'),
    amount: ready ? { amount: preview.data.amount, currency: preview.data.currency, locale: preview.data.locale } : null,
    cancelText: t('cancel'),
    errorText,
    confirmDisabled: !ready,
    onConfirm: confirm,
    onCancel: onClose,
  }, body);
}
