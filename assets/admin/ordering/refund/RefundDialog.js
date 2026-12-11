import React, { useEffect, useMemo, useState } from 'react';
import { Checkbox, Number as NumberInput } from 'sulu-admin-bundle/components';
import { Radio, RadioGroup } from 'sulu-admin-bundle/components/Radio';
import { translate } from 'sulu-admin-bundle/utils';
import ConsequenceDialog from '../../shared/ui/ConsequenceDialog';
import { color, fontSize, space } from '../../shared/ui/tokens';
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
  legend: { padding: 0, marginBottom: space.s, fontSize: fontSize.body, fontWeight: 700 },
  lines: { listStyle: 'none', margin: `${space.s}px 0 0`, padding: `0 0 0 ${space.l * 1.5}px`, display: 'grid', gap: space.s },
  line: { display: 'flex', alignItems: 'center', justifyContent: 'space-between', gap: space.m, fontSize: fontSize.body },
  left: { display: 'block', color: color.muted, fontSize: fontSize.small },
  quantity: { width: 96, flex: 'none' },
  status: { margin: 0, color: color.muted, fontSize: fontSize.body },
  problem: { margin: `${space.s}px 0 0`, color: color.error, fontSize: fontSize.body },
  places: { marginTop: space.l },
};

function Selection({ name, lines, selection, disabled, onChange }) {
  const setMode = (mode) => onChange({ ...selection, mode });

  return h('div', { role: 'radiogroup', 'aria-label': t('what') },
    h('p', { style: styles.legend }, t('what')),
    h(RadioGroup, { value: selection.mode, disabled, onChange: setMode },
      h(Radio, { name, value: Mode.ALL }, t('everything')),
      h(Radio, { name, value: Mode.PART }, t('part')),
    ),
    selection.mode === Mode.PART
      ? h('ul', { style: styles.lines },
        ...lines.map((line) => {
          const id = `${name}-line-${line.key}`;

          return h('li', { key: line.key, style: styles.line },
            h('label', { htmlFor: id },
              line.label,
              h('span', { style: styles.left }, t('left', { left: line.left, quantity: line.quantity })),
            ),
            h('div', { style: styles.quantity },
              h(NumberInput, {
                id,
                min: 0,
                max: line.left,
                step: 1,
                value: selection.quantities[line.key] ?? 0,
                disabled,
                onChange: (value) => onChange(withQuantity(selection, line, value)),
              }),
            ),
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
            h(Checkbox, { checked: releasePlaces, disabled: attempted, onChange: setReleasePlaces },
              t('release_places', { count: places }),
            ),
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
