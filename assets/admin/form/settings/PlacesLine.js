import React from 'react';
import { translate } from 'sulu-admin-bundle/utils';
import { placesLine } from './formSettingsExtensions';

const h = React.createElement;

/**
 * "12 of 50 places taken" under the maximum number of registrations, from the overview's registrations count and
 * the maximum as typed. Says nothing for a new form or when the count cannot be loaded.
 */
export default class PlacesLine extends React.Component {
  state = { taken: null };

  componentDidMount() {
    const id = this.props.router?.attributes?.id;
    if (!id) {
      return;
    }
    this.controller = new AbortController();
    fetch(`/admin/api/hive/forms/${encodeURIComponent(id)}/overview`, {
      credentials: 'same-origin',
      headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
      signal: this.controller.signal,
    })
      .then((response) => (response.ok ? response.json() : null))
      .then((data) => {
        const taken = data?.blocks?.registrations?.taken;
        if (Number.isInteger(taken)) {
          this.setState({ taken });
        }
      })
      .catch(() => {});
  }

  componentWillUnmount() {
    this.controller?.abort();
  }

  render() {
    const line = placesLine(this.state.taken, this.props.value);

    return line
      ? h('p', { className: 'yh-hint' }, translate('yiggle_hive.form.overview.registrations_of_max', line))
      : null;
  }
}
