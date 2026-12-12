import { listFieldTransformerRegistry } from 'sulu-admin-bundle/containers';
import PaymentStatusFieldTransformer from './PaymentStatusFieldTransformer';
import settingsSectionRegistry from '../shared/settings/settingsSectionRegistry';
import { PAYMENT_SETTINGS_EXTENSIONS } from './paymentSettingsExtensions';

export function registerPayment() {
  listFieldTransformerRegistry.add('hive_payment_status', new PaymentStatusFieldTransformer());
  Object.entries(PAYMENT_SETTINGS_EXTENSIONS)
    .forEach(([sectionKey, extension]) => settingsSectionRegistry.add(sectionKey, extension));
}
