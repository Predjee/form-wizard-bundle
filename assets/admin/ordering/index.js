import { fieldRegistry } from 'sulu-admin-bundle/containers';
import { registerActionDialog } from '../submission/sections/actionDialogs';
import InvoiceNumberPreviewField from './InvoiceNumberPreviewField';
import OfflinePaymentDialog from './offlinePayment/OfflinePaymentDialog';
import RefundDialog from './refund/RefundDialog';
import settingsSectionRegistry from '../shared/settings/settingsSectionRegistry';
import { SHOP_SETTINGS_EXTENSIONS } from './shopSettingsExtensions';

export function registerOrdering() {
  fieldRegistry.add('hive_invoice_number_preview', InvoiceNumberPreviewField);
  registerActionDialog('refund', RefundDialog);
  registerActionDialog('offline_payment', OfflinePaymentDialog);
  Object.entries(SHOP_SETTINGS_EXTENSIONS)
    .forEach(([sectionKey, extension]) => settingsSectionRegistry.add(sectionKey, extension));
}
