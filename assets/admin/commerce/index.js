import { fieldRegistry } from 'sulu-admin-bundle/containers';
import { formToolbarActionRegistry } from 'sulu-admin-bundle/views';
import DownloadCodesToolbarAction from './DownloadCodesToolbarAction';
import ViewLinkField from './ViewLinkField';

export function registerCommerce() {
  fieldRegistry.add('fw_view_link', ViewLinkField);
  formToolbarActionRegistry.add('yiggle_form_wizard.download_codes', DownloadCodesToolbarAction);
}
