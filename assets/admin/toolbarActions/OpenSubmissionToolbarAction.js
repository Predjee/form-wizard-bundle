import React from 'react';
import { AbstractListToolbarAction } from 'sulu-admin-bundle/views';
import { translate } from 'sulu-admin-bundle/utils';
import { action, extendObservable } from 'mobx';
import SubmissionOverlay from './SubmissionOverlay';

export default class OpenSubmissionToolbarAction extends AbstractListToolbarAction {
  constructor(...args) {
    super(...args);

    extendObservable(this, { openId: null });
    this.setOpenId = action((id) => {
      this.openId = id;
    });
    this.handleClick = () => this.setOpenId(this.listStore.selectionIds[0] ?? null);
    this.handleClose = () => this.setOpenId(null);
    this.handleSaved = () => {
      this.setOpenId(null);
      this.listStore.reload();
    };
  }

  getNode() {
    return React.createElement(SubmissionOverlay, {
      key: 'yiggle_form_wizard.open_submission',
      id: this.openId,
      editable: this.options.editable === true,
      onClose: this.handleClose,
      onSaved: this.handleSaved,
    });
  }

  getToolbarItemConfig() {
    return {
      type: 'button',
      label: translate('yiggle_form_wizard.submissions.detail.open'),
      icon: 'su-eye',
      disabled: this.listStore.selectionIds.length !== 1,
      onClick: this.handleClick,
    };
  }
}
