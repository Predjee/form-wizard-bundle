import { fieldRegistry, viewRegistry } from 'sulu-admin-bundle/containers';
import { initializer } from 'sulu-admin-bundle/services';
import RedirectView from './RedirectView';
import WebhooksField from './WebhooksField';
import { setRefundsAvailable } from './webhookRows';

export function registerWebhook() {
  fieldRegistry.add('fw_webhooks', WebhooksField);
  viewRegistry.add('yiggle_hive.redirect', RedirectView);
  initializer.addUpdateConfigHook('yiggle_hive_notification', (config) => setRefundsAvailable(config?.refundsAvailable));
}
