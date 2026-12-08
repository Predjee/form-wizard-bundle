import { fieldRegistry, listFieldTransformerRegistry, viewRegistry } from 'sulu-admin-bundle/containers';
import { formToolbarActionRegistry } from 'sulu-admin-bundle/views';
import DiscountKindView from './discounts/DiscountKindView';
import DiscountOpenView from './discounts/DiscountOpenView';
import DownloadCodesToolbarAction from './DownloadCodesToolbarAction';
import { registerActionDialog } from '../submission/sections/actionDialogs';
import InvoiceNumberPreviewField from './InvoiceNumberPreviewField';
import PaymentStatusFieldTransformer from './PaymentStatusFieldTransformer';
import RefundDialog from './refund/RefundDialog';
import settingsSectionRegistry from '../shared/settings/settingsSectionRegistry';
import { PAYMENT_SETTINGS_EXTENSIONS } from './settings/paymentSettingsExtensions';
import { SHOP_SETTINGS_EXTENSIONS } from './settings/shopSettingsExtensions';
import TaxRatesField from './TaxRatesField';
import ViewLinkField from './ViewLinkField';

export function registerCommerce() {
  fieldRegistry.add('fw_view_link', ViewLinkField);
  fieldRegistry.add('fw_invoice_number_preview', InvoiceNumberPreviewField);
  fieldRegistry.add('hive_tax_rates', TaxRatesField);
  listFieldTransformerRegistry.add('fw_payment_status', new PaymentStatusFieldTransformer());
  formToolbarActionRegistry.add('yiggle_hive.download_codes', DownloadCodesToolbarAction);
  viewRegistry.add('yiggle_hive.discount_kind', DiscountKindView);
  viewRegistry.add('yiggle_hive.discount_open', DiscountOpenView);
  registerActionDialog('refund', RefundDialog);
  Object.entries({ ...PAYMENT_SETTINGS_EXTENSIONS, ...SHOP_SETTINGS_EXTENSIONS })
    .forEach(([sectionKey, extension]) => settingsSectionRegistry.add(sectionKey, extension));
}
