import React from 'react';
import { translate } from 'sulu-admin-bundle/utils';

export default class ConditionBlockPreviewTransformer {
  transform(value) {
    if (!value || !Array.isArray(value.rules) || value.rules.length === 0) {
      return null;
    }

    return React.createElement('p', null, translate('yiggle_form_wizard.admin.condition.badge'));
  }
}
