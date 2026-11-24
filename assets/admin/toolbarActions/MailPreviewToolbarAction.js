import React from 'react';
import { AbstractFormToolbarAction } from 'sulu-admin-bundle/views';
import { translate } from 'sulu-admin-bundle/utils';
import { action, extendObservable } from 'mobx';
import MailPreviewDialog from './MailPreviewDialog';

export default class MailPreviewToolbarAction extends AbstractFormToolbarAction {
  constructor(...args) {
    super(...args);

    extendObservable(this, { open: false });
    this.setOpen = action((open) => {
      this.open = open;
    });
  }

  getNode() {
    return React.createElement(MailPreviewDialog, {
      key: 'yiggle_form_wizard.mail_preview',
      data: this.resourceFormStore.data,
      open: this.open,
      onClose: () => this.setOpen(false),
    });
  }

  getToolbarItemConfig() {
    return {
      type: 'button',
      label: translate('yiggle_form_wizard.admin.mail_preview.button'),
      icon: 'su-eye',
      onClick: () => this.setOpen(true),
    };
  }
}
