import React from 'react';
import { Button } from 'sulu-admin-bundle/components';
import { withToolbar } from 'sulu-admin-bundle/containers';
import { translate } from 'sulu-admin-bundle/utils';
import { SETTINGS_CSS } from '../../shared/settings/settingsStyles';
import { ChoiceCards, color, fontSize, radius, space } from '../../shared/ui';
import { DISCOUNT_KINDS, viewOfKind } from './discountKinds';

const h = React.createElement;
const t = (key) => translate(`yiggle_hive.commerce.discount_codes.${key}`);

const styles = {
  page: { maxWidth: 760, padding: `${space.xl}px 0`, color: color.text, fontSize: 15, lineHeight: 1.5 },
  panel: { display: 'grid', gap: space.xl, padding: space.xl, border: `1px solid ${color.border}`, borderRadius: radius.panel, background: color.surface },
  title: { margin: 0, fontSize: fontSize.title, fontWeight: 700 },
};

// Asks which kind of discount to add before the details view of that kind opens (FW-1018).
class DiscountKindView extends React.Component {
  state = { kind: DISCOUNT_KINDS[0] };

  next = () => {
    const { route, router } = this.props;
    router.navigate(viewOfKind(this.state.kind, route.options));
  };

  render() {
    return h('div', { style: styles.page, 'data-hive-screen': 'discount-kind' },
      h('style', null, SETTINGS_CSS),
      h('div', { style: styles.panel },
        h('h2', { style: styles.title }, t('add_first')),
        h(ChoiceCards, {
          name: 'discount-kind',
          legend: t('kind_question'),
          value: this.state.kind,
          choices: DISCOUNT_KINDS.map((kind) => ({ value: kind, label: t(`kind_${kind}`), help: t(`kind_${kind}_info`) })),
          onChange: (kind) => this.setState({ kind }),
        }),
        h('div', null, h(Button, { skin: 'primary', onClick: this.next }, t('next')))));
  }
}

export default withToolbar(DiscountKindView, function () {
  const { route, router } = this.props;

  return {
    backButton: { onClick: () => router.navigate(route.options.backView) },
    items: [],
  };
});
