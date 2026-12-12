import React from 'react';
import { amountText, currencyAffix, parseAmount } from './money';
import { ensureUiStyles } from './uiStyles';

const h = React.createElement;

/**
 * An amount with the currency symbol of the form beside it. Accepts a comma or a dot as decimal mark and reports the
 * amount as a number, or undefined when emptied; text that is no amount stays visible, marked invalid, until fixed.
 */
export default class MoneyInput extends React.Component {
  state = { draft: null };

  handleChange = (event) => {
    const draft = event.target.value;
    const amount = parseAmount(draft);
    this.setState({ draft });
    if (amount !== null) {
      this.props.onChange(amount);
    }
  };

  handleBlur = () => {
    if (parseAmount(this.state.draft) !== null) {
      this.setState({ draft: null });
    }
    this.props.onBlur?.();
  };

  render() {
    ensureUiStyles();
    const { id, value, currency, locale, invalid = false, disabled = false, describedBy } = this.props;
    const { draft } = this.state;
    const affix = currencyAffix(currency, locale);
    const unreadable = draft !== null && parseAmount(draft) === null;
    const symbol = affix ? h('span', { className: 'yh-money__symbol', 'aria-hidden': 'true' }, affix.symbol) : null;

    return h('span', { className: `yh-money${affix?.after ? ' yh-money--after' : ''}` },
      affix?.after ? null : symbol,
      h('input', {
        id,
        className: 'yh-input yh-money__input',
        type: 'text',
        inputMode: affix?.digits === 0 ? 'numeric' : 'decimal',
        autoComplete: 'off',
        value: draft ?? amountText(value, locale, affix?.digits ?? 2),
        disabled,
        'aria-invalid': invalid || unreadable ? 'true' : undefined,
        'aria-describedby': describedBy,
        onChange: this.handleChange,
        onBlur: this.handleBlur,
      }),
      affix?.after ? symbol : null);
  }
}
