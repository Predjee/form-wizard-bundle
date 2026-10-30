import { AbstractFormToolbarAction } from 'sulu-admin-bundle/views';
import snackbarStore from 'sulu-admin-bundle/stores/snackbarStore';
import { translate } from 'sulu-admin-bundle/utils';
import { action, extendObservable } from 'mobx';

const t = (key, parameters) => translate(`yiggle_form_wizard.admin.test_mail.${key}`, parameters);

export default class TestMailToolbarAction extends AbstractFormToolbarAction {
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

  handleClick() {
    const id = this.resourceFormStore?.id;
    if (!id) {
      return;
    }

    // The mail is built from the saved form, so unsaved changes would not show up.
    if (this.resourceFormStore.dirty) {
      this.notify('warning', t('save_first'));
      return;
    }

    this.setLoading(true);
    fetch(`/admin/api/fw/forms/${id}/test-mail`, {
      method: 'POST',
      credentials: 'same-origin',
      headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
    })
      .then((response) => response.json().catch(() => ({})).then((data) => ({ ok: response.ok, data })))
      .then(({ ok, data }) => {
        if (!ok) {
          throw new Error(data?.message || t('error'));
        }
        this.notify('success', t('sent', { email: data.to }));
      })
      .catch((error) => this.notify('error', error.message))
      .finally(() => this.setLoading(false));
  }

  getToolbarItemConfig() {
    return {
      type: 'button',
      label: t('button'),
      icon: 'su-envelope',
      loading: this.loading,
      disabled: this.loading || !this.resourceFormStore?.id,
      onClick: this.handleClick,
    };
  }
}
