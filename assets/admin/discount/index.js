import { fieldRegistry, viewRegistry } from 'sulu-admin-bundle/containers';
import { formToolbarActionRegistry } from 'sulu-admin-bundle/views';
import DiscountAmountField from './DiscountAmountField';
import DiscountKindView from './DiscountKindView';
import DiscountOpenView from './DiscountOpenView';
import DownloadCodesToolbarAction from './DownloadCodesToolbarAction';

export function registerDiscount() {
  fieldRegistry.add('hive_discount_amount', DiscountAmountField);
  formToolbarActionRegistry.add('yiggle_hive.download_codes', DownloadCodesToolbarAction);
  viewRegistry.add('yiggle_hive.discount_kind', DiscountKindView);
  viewRegistry.add('yiggle_hive.discount_open', DiscountOpenView);
}
