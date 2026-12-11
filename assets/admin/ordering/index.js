import { fieldRegistry } from 'sulu-admin-bundle/containers';
import { registerActionDialog } from '../submission/sections/actionDialogs';
import InvoiceNumberPreviewField from './InvoiceNumberPreviewField';
import RefundDialog from './refund/RefundDialog';
import settingsSectionRegistry from '../shared/settings/settingsSectionRegistry';
import { SHOP_SETTINGS_EXTENSIONS } from './shopSettingsExtensions';

export function registerOrdering() {
  fieldRegistry.add('hive_invoice_number_preview', InvoiceNumberPreviewField);
  registerActionDialog('refund', RefundDialog);
  Object.entries(SHOP_SETTINGS_EXTENSIONS)
    .forEach(([sectionKey, extension]) => settingsSectionRegistry.add(sectionKey, extension));
}
