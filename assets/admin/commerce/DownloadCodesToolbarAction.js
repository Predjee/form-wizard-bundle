import { AbstractFormToolbarAction } from 'sulu-admin-bundle/views';
import snackbarStore from 'sulu-admin-bundle/stores/snackbarStore';
import { translate } from 'sulu-admin-bundle/utils';
import { action, extendObservable } from 'mobx';
import { parseFilenameFromContentDisposition, triggerBrowserDownload } from '../shared/download';

// "Download codes" on a series of discount codes: the codes as a spreadsheet, for a mail merge.
export default class DownloadCodesToolbarAction extends AbstractFormToolbarAction {
  constructor(...args) {
    super(...args);

    extendObservable(this, { loading: false });
    this.setLoading = action((loading) => {
      this.loading = loading;
    });
    this.handleClick = () => this.download();
  }

  download() {
    const id = this.resourceFormStore?.id;
    if (!id) {
      return;
    }

    this.setLoading(true);
    fetch(`/admin/api/fw/discount-code-series/${encodeURIComponent(id)}/download`, {
      method: 'GET',
      headers: { 'X-Requested-With': 'XMLHttpRequest' },
      credentials: 'same-origin',
    })
      .then((response) => {
        if (!response.ok) {
          throw new Error(`HTTP ${response.status}`);
        }
        const filename = parseFilenameFromContentDisposition(response.headers.get('Content-Disposition'), 'codes.xlsx');

        return response.blob().then((blob) => triggerBrowserDownload(blob, filename));
      })
      .catch(() => {
        snackbarStore.add({ type: 'error', text: translate('yiggle_form_wizard.commerce.discount_series.download_failed') }, 6000);
      })
      .finally(() => this.setLoading(false));
  }

  getToolbarItemConfig() {
    return {
      type: 'button',
      label: translate('yiggle_form_wizard.commerce.discount_series.download'),
      icon: 'su-download',
      loading: this.loading,
      disabled: !this.resourceFormStore?.id || this.resourceFormStore.dirty,
      onClick: this.handleClick,
    };
  }
}
