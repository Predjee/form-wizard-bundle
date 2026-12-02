import React from 'react';

// Forwards an old admin address to the view in its "view" option, keeping the route attributes (e.g. the form id).
export default class RedirectView extends React.Component {
  componentDidMount() {
    const { route, router } = this.props;
    const view = route?.options?.view;
    if (router && typeof view === 'string') {
      router.redirect(view, router.attributes);
    }
  }

  render() {
    return null;
  }
}
