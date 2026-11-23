import { AbstractListToolbarAction } from 'sulu-admin-bundle/views';
import snackbarStore from 'sulu-admin-bundle/stores/snackbarStore';
import { translate } from 'sulu-admin-bundle/utils';
import { action, extendObservable } from 'mobx';

const t = (key, parameters) => translate(`yiggle_form_wizard.submissions.resend.${key}`, parameters);

const resend = (id) =>
  fetch(`/admin/api/fw/submissions/${encodeURIComponent(id)}/resend-confirmation`, {
    method: 'POST',
    credentials: 'same-origin',
    headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
  }).then((response) => response.json().catch(() => ({})).then((data) => ({ ok: response.ok, data })));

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
          const { ok, data } = await resend(id);
          if (ok) {
            sent += 1;
            lastMessage = data?.message;
          } else {
            this.notify('error', data?.message || t('error'));
          }
        } catch (error) {
          this.notify('error', t('error'));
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
