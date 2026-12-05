import { fieldRegistry, listFieldTransformerRegistry } from 'sulu-admin-bundle/containers';
import { formToolbarActionRegistry } from 'sulu-admin-bundle/views';
import DownloadCodesToolbarAction from './DownloadCodesToolbarAction';
import { registerActionDialog } from '../submission/sections/actionDialogs';
import InvoiceNumberPreviewField from './InvoiceNumberPreviewField';
import PaymentStatusFieldTransformer from './PaymentStatusFieldTransformer';
import RefundDialog from './refund/RefundDialog';
import TaxRatesField from './TaxRatesField';
import ViewLinkField from './ViewLinkField';

export function registerCommerce() {
  fieldRegistry.add('fw_view_link', ViewLinkField);
  fieldRegistry.add('fw_invoice_number_preview', InvoiceNumberPreviewField);
  fieldRegistry.add('fw_tax_rates', TaxRatesField);
  listFieldTransformerRegistry.add('fw_payment_status', new PaymentStatusFieldTransformer());
  formToolbarActionRegistry.add('yiggle_form_wizard.download_codes', DownloadCodesToolbarAction);
  // The money section's *Refund money…* action opens this dialog (FW-990b).
  registerActionDialog('refund', RefundDialog);
}
