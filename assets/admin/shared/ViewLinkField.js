import React from 'react';
import { Button } from 'sulu-admin-bundle/components';
import { translate } from 'sulu-admin-bundle/utils';

// A button to another admin view, e.g. from the payment tab to the discount codes list. Stores no value.
// With the `id_property` option the target view opens for the id in that property of the form data.
export default function ViewLinkField({ router, formInspector, schemaOptions = {} }) {
  const view = schemaOptions.view?.value;
  const label = schemaOptions.label?.value;
  const idProperty = schemaOptions.id_property?.value;
  if (!router || typeof view !== 'string' || typeof label !== 'string') {
    return null;
  }

  const id = typeof idProperty === 'string' ? formInspector?.getValueByPath(`/${idProperty}`) : undefined;
  if (typeof idProperty === 'string' && !id) {
    return null;
  }

  return React.createElement(
    Button,
    {
      skin: 'secondary',
      icon: 'su-link2',
      onClick: () => (id ? router.navigate(view, { id, locale: router.attributes?.locale }) : router.navigate(view)),
    },
    translate(label),
  );
}
