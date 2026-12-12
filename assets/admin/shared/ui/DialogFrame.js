import React, { useEffect, useRef } from 'react';
import ReactDOM from 'react-dom';
import { nextFocusIndex } from './consequenceDialogState';
import { color, radius, shadow, space } from './tokens';

const h = React.createElement;

export const DIALOG_WIDTH = Object.freeze({ small: 480, large: 760 });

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
  dialog: (width) => ({
    display: 'flex',
    flexDirection: 'column',
    width: '100%',
    maxWidth: width,
    maxHeight: `calc(100vh - ${space.l * 2}px)`,
    padding: space.l * 1.5,
    borderRadius: radius.card,
    background: color.paper,
    color: color.ink,
    boxShadow: shadow.lifted,
    outline: 'none',
  }),
};

// Of a radio group only the checked radio takes Tab; the arrow keys move inside the group, as in any form.
const FOCUSABLE = [
  'a[href]',
  'button:not([disabled])',
  'select:not([disabled])',
  'textarea:not([disabled])',
  'input:not([disabled]):not([type="radio"]):not([type="hidden"])',
  'input[type="radio"]:checked:not([disabled])',
  '[tabindex]:not([tabindex="-1"])',
].join(', ');

export const focusableIn = (element) => [...element.querySelectorAll(FOCUSABLE)];

/**
 * The modal shell of every Hive dialog: a labelled `role="dialog"` above the page, Tab kept inside, Escape handed to
 * `onEscape`, and focus given back to where it was on close. `initialFocus` picks the element focused on open.
 */
export default function DialogFrame({ labelledBy, describedBy, busy = false, width = DIALOG_WIDTH.small, initialFocus, onEscape, dialogRef, children }) {
  const ownRef = useRef(null);
  const frameRef = dialogRef ?? ownRef;
  const initialFocusRef = useRef(initialFocus);
  initialFocusRef.current = initialFocus;

  useEffect(() => {
    const previous = document.activeElement;
    const target = initialFocusRef.current?.(frameRef.current) ?? frameRef.current;
    target?.focus();

    return () => {
      if (previous instanceof HTMLElement && previous.isConnected) {
        previous.focus();
      }
    };
  }, []);

  const handleKeyDown = (event) => {
    if (event.key === 'Escape') {
      event.preventDefault();
      event.stopPropagation();
      onEscape();
    } else if (event.key === 'Tab') {
      event.preventDefault();
      const focusable = focusableIn(frameRef.current);
      const next = nextFocusIndex(focusable.indexOf(document.activeElement), focusable.length, event.shiftKey);
      (next < 0 ? frameRef.current : focusable[next]).focus();
    }
  };

  return ReactDOM.createPortal(
    h('div', { style: styles.backdrop },
      h('div', {
        ref: frameRef,
        role: 'dialog',
        'aria-modal': 'true',
        'aria-labelledby': labelledBy,
        'aria-describedby': describedBy,
        'aria-busy': busy ? 'true' : undefined,
        tabIndex: -1,
        style: styles.dialog(width),
        onKeyDown: handleKeyDown,
      }, children)),
    document.body,
  );
}
