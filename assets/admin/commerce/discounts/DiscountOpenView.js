import React from 'react';
import { Loader } from 'sulu-admin-bundle/components';
import { withToolbar } from 'sulu-admin-bundle/containers';
import { ResourceRequester } from 'sulu-admin-bundle/services';
import { translate } from 'sulu-admin-bundle/utils';
import { color, fontSize, space } from '../../shared/ui';
import { viewOfKind } from './discountKinds';

const h = React.createElement;

const style = { padding: `${space.xl}px 0`, color: color.error, fontSize: fontSize.body, fontWeight: 600 };

// A row of the one discount list can be a code or a series; the server says which, then its details view opens.
class DiscountOpenView extends React.Component {
  state = { failed: false };

  componentDidMount() {
    const { route, router } = this.props;
    ResourceRequester.get(route.options.resourceKey, { id: router.attributes.id })
      .then((discount) => router.redirect(viewOfKind(discount.kind, route.options), { id: discount.id }))
      .catch(() => this.setState({ failed: true }));
  }

  render() {
    return this.state.failed
      ? h('p', { role: 'alert', style }, translate('yiggle_hive.commerce.discount_codes.open_failed'))
      : h(Loader);
  }
}

export default withToolbar(DiscountOpenView, function () {
  const { route, router } = this.props;

  return {
    backButton: { onClick: () => router.navigate(route.options.backView) },
    items: [],
  };
});
