import React from 'react';
import Icon from './Icon';
import { ICONS } from './icons';
import { ensureUiStyles } from './uiStyles';

const h = React.createElement;

/**
 * A few choices with consequences, side by side as cards, each with an icon and a line of explanation. Native radio
 * buttons, so arrow keys move between them.
 *
 * @param {{name: string, legend: string, value: *, choices: Array<{value: *, label: string, help?: string, icon?: string}>}} props
 */
export default function ChoiceCards({ name, legend, value, choices, disabled = false, describedBy, onChange }) {
  ensureUiStyles();
  return h('fieldset', { className: 'yh-choices', 'aria-describedby': describedBy },
    h('legend', { className: 'yh-label' }, legend),
    choices.map((choice) => h('label', { key: String(choice.value), className: 'yh-choice' },
      h('input', {
        type: 'radio',
        name,
        value: String(choice.value),
        checked: String(value) === String(choice.value),
        disabled,
        onChange: () => onChange(choice.value),
      }),
      ICONS[choice.icon] ? h('span', { className: 'yh-choice__icon' }, h(Icon, { name: choice.icon, size: 20 })) : null,
      h('span', { className: 'yh-choice__check' }, h(Icon, { name: 'check', size: 14 })),
      h('strong', { className: 'yh-choice__label' }, choice.label),
      choice.help ? h('span', { className: 'yh-choice__help' }, choice.help) : null)));
}
