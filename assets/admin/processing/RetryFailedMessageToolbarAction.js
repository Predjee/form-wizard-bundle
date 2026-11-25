import { AbstractListToolbarAction } from 'sulu-admin-bundle/views';
import snackbarStore from 'sulu-admin-bundle/stores/snackbarStore';
import { translate } from 'sulu-admin-bundle/utils';
import { action, extendObservable } from 'mobx';

const t = (key, parameters) => translate(`yiggle_form_wizard.processing.retry.${key}`, parameters);

const retry = (id) =>
  fetch(`/admin/api/fw/processing/failed-messages/${encodeURIComponent(id)}/retry`, {
    method: 'POST',
    credentials: 'same-origin',
    headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
  }).then((response) => response.json().catch(() => ({})).then((data) => ({ ok: response.ok, data })));

export default class RetryFailedMessageToolbarAction extends AbstractListToolbarAction {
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

  async handleClick() {
    const ids = [...this.listStore.selectionIds];
    if (ids.length === 0) {
      return;
    }

    this.setLoading(true);
    let queued = 0;
    try {
      for (const id of ids) {
        try {
          const { ok } = await retry(id);
          if (ok) {
            queued += 1;
          } else {
            this.notify('error', t('error'));
          }
        } catch (error) {
          this.notify('error', t('error'));
        }
      }
    } finally {
      this.setLoading(false);
    }

    if (queued > 0) {
      this.notify('success', ids.length === 1 ? t('queued') : t('done', { count: queued }));
    }
    this.listStore.clearSelection();
    this.listStore.reload();
  }

  getToolbarItemConfig() {
    return {
      type: 'button',
      label: t('button'),
      icon: 'su-sync',
      loading: this.loading,
      disabled: this.loading || this.listStore.selectionIds.length === 0,
      onClick: this.handleClick,
    };
  }
}
