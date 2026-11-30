import { AbstractFormToolbarAction } from 'sulu-admin-bundle/views';
import snackbarStore from 'sulu-admin-bundle/stores/snackbarStore';
import { translate } from 'sulu-admin-bundle/utils';

const t = (key) => translate(`yiggle_form_wizard.form.preview.${key}`);

export default class FormPreviewToolbarAction extends AbstractFormToolbarAction {
  constructor(...args) {
    super(...args);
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

    // The preview renders the saved form, so unsaved changes would not show up.
    if (this.resourceFormStore.dirty) {
      this.notify('warning', t('save_first'));
      return;
    }

    // Opened before the request, so pop-up blockers treat it as a direct result of the click.
    const tab = window.open('', '_blank');
    fetch(`/admin/api/fw/forms/${encodeURIComponent(id)}/preview-link`, {
      credentials: 'same-origin',
      headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
    })
      .then((response) => (response.ok ? response.json() : Promise.reject(new Error(t('error')))))
      .then((data) => {
        if (!data?.url) {
          throw new Error(t('error'));
        }
        if (tab) {
          tab.opener = null;
          tab.location.href = data.url;
        } else {
          window.open(data.url, '_blank', 'noopener');
        }
      })
      .catch((error) => {
        tab?.close();
        this.notify('error', error.message);
      });
  }

  getToolbarItemConfig() {
    return {
      type: 'button',
      label: t('button'),
      icon: 'su-eye',
      disabled: !this.resourceFormStore?.id,
      onClick: this.handleClick,
    };
  }
}
