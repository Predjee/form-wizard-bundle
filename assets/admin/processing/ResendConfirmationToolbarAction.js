import { AbstractListToolbarAction } from 'sulu-admin-bundle/views';
import snackbarStore from 'sulu-admin-bundle/stores/snackbarStore';
import { translate } from 'sulu-admin-bundle/utils';
import { action, extendObservable } from 'mobx';
import { resendConfirmation } from '../submission/inbox/inboxRequests';

const t = (key, parameters) => translate(`yiggle_hive.submission.inbox.resend.${key}`, parameters);

export default class ResendConfirmationToolbarAction extends AbstractListToolbarAction {
  constructor(...args) {
    super(...args);

    extendObservable(this, { loading: false });
    this.setLoading = action((state) => {
      this.loading = state;
    });
    this.handleClick = this.handleClick.bind(this);
  }

  notify(type, text) {
    snackbarStore.add({ type, text }, 6000);
  }

  // One at a time, so a mail server limit is not hit by a burst and each failure gets its own message.
  async handleClick() {
    const ids = [...this.listStore.selectionIds];
    if (ids.length === 0) {
      return;
    }

    this.setLoading(true);
    let sent = 0;
    let lastMessage = null;
    try {
      for (const id of ids) {
        try {
          const data = await resendConfirmation(id);
          sent += 1;
          lastMessage = data?.message;
        } catch (error) {
          this.notify('error', error.message || t('error'));
        }
      }
    } finally {
      this.setLoading(false);
    }

    if (sent > 0) {
      this.notify('success', ids.length === 1 ? lastMessage || t('sent_all') : t('done', { count: sent }));
    }
    this.listStore.clearSelection();
    this.listStore.reload();
  }

  getToolbarItemConfig() {
    return {
      type: 'button',
      label: t('button'),
      icon: 'su-envelope',
      loading: this.loading,
      disabled: this.loading || this.listStore.selectionIds.length === 0,
      onClick: this.handleClick,
    };
  }
}
