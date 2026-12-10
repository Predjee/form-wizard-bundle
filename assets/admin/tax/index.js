import { fieldRegistry } from 'sulu-admin-bundle/containers';
import TaxRatesField from './TaxRatesField';

export function registerTax() {
  fieldRegistry.add('hive_tax_rates', TaxRatesField);
}
