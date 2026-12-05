import React, { useEffect, useRef, useState } from 'react';
import ReactDOM from 'react-dom';
import { confirmLabel, createConfirmation, nextFocusIndex, Phase } from './consequenceDialogState';
import { formatMoney } from './money';
import { color, fontSize, radius, space } from './tokens';

const h = React.createElement;

const button = {
  minHeight: 32,
  padding: `0 ${space.l}px`,
  borderRadius: radius.control,
  fontSize: fontSize.body,
  cursor: 'pointer',
};

const styles = {
  backdrop: {
    position: 'fixed',
    inset: 0,
    zIndex: 10000,
    display: 'flex',
    alignItems: 'center',
    justifyContent: 'center',
    padding: space.l,
    background: color.backdrop,
  },
  dialog: {
    width: '100%',
    maxWidth: 480,
    padding: space.l * 1.5,
    borderRadius: radius.control,
    background: color.surface,
    color: color.text,
    boxShadow: '0 8px 24px rgba(0, 0, 0, 0.2)',
    outline: 'none',
  },
  title: { margin: `0 0 ${space.m}px`, fontSize: fontSize.title, fontWeight: 700 },
  consequences: { margin: `0 0 ${space.m}px`, paddingLeft: space.l * 1.25, fontSize: fontSize.body, lineHeight: 1.5 },
  notice: {
    margin: `0 0 ${space.m}px`,
    padding: `${space.s}px ${space.m}px`,
    border: `1px solid ${color.warningBorder}`,
    borderRadius: radius.control,
    background: color.warningSurface,
    color: color.warningText,
    fontSize: fontSize.body,
  },
  error: { margin: `0 0 ${space.m}px`, color: color.error, fontSize: fontSize.body },
  choices: { margin: `0 0 ${space.m}px`, padding: 0, border: 0, minWidth: 0 },
  actions: { display: 'flex', justifyContent: 'flex-end', gap: space.s, marginTop: space.l },
  cancel: { ...button, border: `1px solid ${color.border}`, background: color.surface, color: color.text },
  confirm: { ...button, border: `1px solid ${color.accentStrong}`, background: color.accentStrong, color: color.surface, fontWeight: 700 },
};

const disabled = (style, isDisabled) => (isDisabled ? { ...style, opacity: 0.5, cursor: 'not-allowed' } : style);

let instances = 0;

// Of a radio group only the checked radio takes Tab; the arrow keys move inside the group, as in any form.
const FOCUSABLE = 'button:not([disabled]), select:not([disabled]), input:not([disabled]):not([type="radio"]), input[type="radio"]:checked:not([disabled])';

const focusableIn = (element) => [...element.querySelectorAll(FOCUSABLE)];

/**
 * Confirms a money action after stating its consequences. `onConfirm` returns a promise; while it runs both buttons
 * are disabled and Escape does nothing, so the action can never start twice. The caller closes the dialog on success.
 * `children` are choices above the consequences (the refund's selection); they are disabled while the action runs, and
 * `confirmDisabled` holds the confirm button back until the choices make sense.
 */
export default function ConsequenceDialog({
  open,
  title,
  consequences,
  irreversibleText,
  action,
  amount,
  cancelText,
  errorText,
  onConfirm,
  onCancel,
  children = null,
  confirmDisabled = false,
}) {
  const [phase, setPhase] = useState(Phase.IDLE);
  const [ids] = useState(() => {
    instances += 1;
    return { title: `fw-consequence-title-${instances}`, body: `fw-consequence-body-${instances}` };
  });
  const dialogRef = useRef(null);
  const cancelRef = useRef(null);
  const confirmRef = useRef(null);
  const onConfirmRef = useRef(onConfirm);
  onConfirmRef.current = onConfirm;
  const confirmation = useRef(null);
  if (confirmation.current === null) {
    confirmation.current = createConfirmation(() => onConfirmRef.current(), setPhase);
  }

  useEffect(() => {
    if (!open) {
      return undefined;
    }
    confirmation.current = createConfirmation(() => onConfirmRef.current(), setPhase);
    setPhase(Phase.IDLE);
    const previous = document.activeElement;
    cancelRef.current?.focus();

    return () => {
      if (previous instanceof HTMLElement && previous.isConnected) {
        previous.focus();
      }
    };
  }, [open]);

  useEffect(() => {
    if (phase === Phase.SUBMITTING) {
      dialogRef.current?.focus();
    } else if (phase === Phase.FAILED) {
      confirmRef.current?.focus();
    }
  }, [phase]);

  if (!open) {
    return null;
  }

  const submitting = phase === Phase.SUBMITTING;
  const canConfirm = !confirmDisabled && (phase === Phase.IDLE || phase === Phase.FAILED);
  const cancel = () => {
    if (confirmation.current.canCancel()) {
      onCancel();
    }
  };

  const handleKeyDown = (event) => {
    if (event.key === 'Escape') {
      event.preventDefault();
      event.stopPropagation();
      cancel();
    } else if (event.key === 'Tab') {
      event.preventDefault();
      const focusable = focusableIn(dialogRef.current);
      const next = nextFocusIndex(focusable.indexOf(document.activeElement), focusable.length, event.shiftKey);
      (next < 0 ? dialogRef.current : focusable[next]).focus();
    }
  };

  const formattedAmount = amount ? formatMoney(amount.amount, amount.currency, amount.locale) : null;

  return ReactDOM.createPortal(
    h(
      'div',
      { style: styles.backdrop },
      h(
        'div',
        {
          ref: dialogRef,
          role: 'dialog',
          'aria-modal': 'true',
          'aria-labelledby': ids.title,
          'aria-describedby': ids.body,
          'aria-busy': submitting ? 'true' : undefined,
          tabIndex: -1,
          style: styles.dialog,
          onKeyDown: handleKeyDown,
        },
        h('h2', { id: ids.title, style: styles.title }, title),
        children ? h('fieldset', { disabled: submitting, style: styles.choices }, children) : null,
        h(
          'div',
          { id: ids.body },
          h('ul', { style: styles.consequences }, ...consequences.map((sentence, index) => h('li', { key: index }, sentence))),
          irreversibleText ? h('p', { style: styles.notice }, irreversibleText) : null,
        ),
        phase === Phase.FAILED ? h('p', { role: 'alert', style: styles.error }, errorText) : null,
        h(
          'div',
          { style: styles.actions },
          h('button', { ref: cancelRef, type: 'button', disabled: submitting, style: disabled(styles.cancel, submitting), onClick: cancel }, cancelText),
          h(
            'button',
            {
              ref: confirmRef,
              type: 'button',
              disabled: !canConfirm,
              style: disabled(styles.confirm, !canConfirm),
              onClick: () => confirmation.current.confirm(),
            },
            confirmLabel(action, formattedAmount),
          ),
        ),
      ),
    ),
    document.body,
  );
}
