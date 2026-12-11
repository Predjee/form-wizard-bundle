import React from 'react';
import { Icon } from 'sulu-admin-bundle/components';
import { CATEGORY_TONES } from './builderStyles';

const h = React.createElement;

/** The field type's icon on the colour of its palette group; decorative, the label next to it names the type. */
export function FieldTile({ icon, category }) {
  const tone = CATEGORY_TONES[category] ?? CATEGORY_TONES.advanced;

  return h('span', { className: 'hive-field__tile', 'aria-hidden': true, style: tone }, h(Icon, { name: icon }));
}
