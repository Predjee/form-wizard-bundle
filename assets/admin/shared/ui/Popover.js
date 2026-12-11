import React, { useEffect, useRef, useState } from 'react';
import Button from './Button';
import { isOutside, menuFocusIndex } from './components';
import { ensureUiStyles } from './uiStyles';

const h = React.createElement;

const FOCUSABLE = 'button:not(:disabled), [href], input:not(:disabled), select:not(:disabled), textarea:not(:disabled), [tabindex]:not([tabindex="-1"])';

let lastId = 0;

/**
 * A panel that opens from a button. Escape closes it and returns focus to the button; a click outside closes it and
 * leaves focus where the editor clicked. `children` may be a function that receives `close`. A `menu` popover is a
 * narrow list of actions behind a button that may show only its icon; the arrow keys, Home and End move through it.
 */
export default function Popover({
  label, title, icon, variant = 'secondary', small = true, iconOnly = false, menu = false, align = 'start', children,
}) {
  ensureUiStyles();
  const [open, setOpen] = useState(false);
  const trigger = useRef(null);
  const panel = useRef(null);
  const ids = useRef(null);
  if (ids.current === null) {
    lastId += 1;
    ids.current = { panel: `yh-popover-${lastId}`, title: `yh-popover-${lastId}-title` };
  }

  const close = (returnFocus = true) => {
    setOpen(false);
    if (returnFocus) {
      trigger.current?.focus();
    }
  };

  useEffect(() => {
    if (!open) {
      return undefined;
    }

    (panel.current?.querySelector(FOCUSABLE) ?? panel.current)?.focus();
    const onPointerDown = (event) => {
      if (isOutside(event.target, [panel.current, trigger.current])) {
        setOpen(false);
      }
    };
    document.addEventListener('pointerdown', onPointerDown);

    return () => document.removeEventListener('pointerdown', onPointerDown);
  }, [open]);

  const onKeyDown = (event) => {
    if (!open) {
      return;
    }
    if (event.key === 'Escape') {
      event.stopPropagation();
      close();

      return;
    }
    if (!menu) {
      return;
    }
    const items = Array.from(panel.current?.querySelectorAll('button:not(:disabled)') ?? []);
    const next = menuFocusIndex(event.key, items.indexOf(document.activeElement), items.length);
    if (next !== null) {
      event.preventDefault();
      items[next].focus();
    }
  };

  return h('div', { className: 'yh-popover-anchor', onKeyDown },
    h(Button, {
      ref: trigger,
      variant,
      small,
      icon,
      iconOnly,
      'aria-expanded': open ? 'true' : 'false',
      'aria-controls': open ? ids.current.panel : undefined,
      onClick: () => setOpen(!open),
    }, label),
    open
      ? h('div', {
        ref: panel,
        id: ids.current.panel,
        role: 'dialog',
        'aria-labelledby': title ? ids.current.title : undefined,
        'aria-label': title ? undefined : label,
        tabIndex: -1,
        className: ['yh-popover', align === 'end' && 'yh-popover--end', menu && 'yh-popover--menu'].filter(Boolean).join(' '),
      },
      title ? h('h3', { id: ids.current.title, className: 'yh-popover__title' }, title) : null,
      h(menu ? 'div' : React.Fragment, menu ? { className: 'yh-menu' } : null, typeof children === 'function' ? children({ close }) : children))
      : null);
}
