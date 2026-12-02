import React from 'react';
import { Button } from 'sulu-admin-bundle/components';
import { translate } from 'sulu-admin-bundle/utils';

// A button to another admin view, e.g. from the payment tab to the discount codes list. Stores no value.
export default function ViewLinkField({ router, schemaOptions = {} }) {
  const view = schemaOptions.view?.value;
  const label = schemaOptions.label?.value;
  if (!router || typeof view !== 'string' || typeof label !== 'string') {
    return null;
  }

  return React.createElement(
    Button,
    { skin: 'secondary', icon: 'su-link2', onClick: () => router.navigate(view) },
    translate(label),
  );
}
