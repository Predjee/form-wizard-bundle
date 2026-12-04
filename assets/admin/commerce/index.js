import { fieldRegistry, listFieldTransformerRegistry } from 'sulu-admin-bundle/containers';
import { formToolbarActionRegistry } from 'sulu-admin-bundle/views';
import DownloadCodesToolbarAction from './DownloadCodesToolbarAction';
import InvoiceNumberPreviewField from './InvoiceNumberPreviewField';
import PaymentStatusFieldTransformer from './PaymentStatusFieldTransformer';
import TaxRatesField from './TaxRatesField';
import ViewLinkField from './ViewLinkField';

export function registerCommerce() {
  fieldRegistry.add('fw_view_link', ViewLinkField);
  fieldRegistry.add('fw_invoice_number_preview', InvoiceNumberPreviewField);
  fieldRegistry.add('fw_tax_rates', TaxRatesField);
  listFieldTransformerRegistry.add('fw_payment_status', new PaymentStatusFieldTransformer());
  formToolbarActionRegistry.add('yiggle_form_wizard.download_codes', DownloadCodesToolbarAction);
}
