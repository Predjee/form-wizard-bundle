import React, { useState } from 'react';
import Button from './Button';
import DialogFrame, { DIALOG_WIDTH, focusableIn } from './DialogFrame';
import { fontSize, space } from './tokens';

const h = React.createElement;

const styles = {
  title: { flex: 'none', margin: `0 0 ${space.m}px`, fontSize: fontSize.title, fontWeight: 700 },
  body: { flex: '1 1 auto', minHeight: 0, overflowY: 'auto', fontSize: fontSize.body, lineHeight: 1.5 },
  actions: { flex: 'none', display: 'flex', flexWrap: 'wrap', justifyContent: 'flex-end', gap: space.s, marginTop: space.l },
};

let instances = 0;

/**
 * A modal dialog in the Hive look with a title, its content and a cancel and an optional confirm button. Escape and
 * the cancel button call `onCancel`. On open the first control in the content takes focus, else the cancel button,
 * so Enter never confirms by accident. A dialog that only states something is described by its content; one with a
 * form (`describedByContent` false) is not, so screen readers do not read every control on open.
 */
export default function Dialog({
  open,
  title,
  size = 'small',
  cancelText,
  confirmText,
  confirmDisabled = false,
  confirmLoading = false,
  onCancel,
  onConfirm,
  describedByContent = true,
  children,
}) {
  const [ids] = useState(() => {
    instances += 1;

    return { title: `yh-dialog-title-${instances}`, body: `yh-dialog-body-${instances}`, cancel: `yh-dialog-cancel-${instances}` };
  });

  if (!open) {
    return null;
  }

  const initialFocus = (frame) => {
    const body = frame.querySelector(`#${ids.body}`);

    return (body ? focusableIn(body)[0] : null) ?? frame.querySelector(`#${ids.cancel}`);
  };

  return h(DialogFrame, {
    labelledBy: ids.title,
    describedBy: describedByContent ? ids.body : undefined,
    busy: confirmLoading,
    width: DIALOG_WIDTH[size] ?? DIALOG_WIDTH.small,
    initialFocus,
    onEscape: () => !confirmLoading && onCancel(),
  },
  h('h2', { id: ids.title, style: styles.title }, title),
  h('div', { id: ids.body, style: styles.body }, children),
  h('div', { style: styles.actions },
    h(Button, { id: ids.cancel, variant: 'secondary', disabled: confirmLoading, onClick: onCancel }, cancelText),
    confirmText
      ? h(Button, { variant: 'primary', disabled: confirmDisabled || confirmLoading, loading: confirmLoading, onClick: onConfirm }, confirmText)
      : null));
}
