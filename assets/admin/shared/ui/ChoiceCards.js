import React from 'react';
import { ensureUiStyles } from './uiStyles';

const h = React.createElement;

/**
 * A few choices with consequences, side by side, each with a line of explanation. Native radio buttons, so arrow
 * keys move between them.
 *
 * @param {{name: string, legend: string, value: *, choices: Array<{value: *, label: string, help?: string}>}} props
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
      h('strong', null, choice.label),
      choice.help ? h('span', null, choice.help) : null)));
}
