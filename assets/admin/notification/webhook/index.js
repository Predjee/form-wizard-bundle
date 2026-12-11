import { fieldRegistry } from 'sulu-admin-bundle/containers';
import { initializer } from 'sulu-admin-bundle/services';
import WebhooksField from './WebhooksField';
import { setRefundsAvailable } from './webhookRows';

export function registerWebhook() {
  fieldRegistry.add('fw_webhooks', WebhooksField);
  initializer.addUpdateConfigHook('yiggle_hive_notification', (config) => setRefundsAvailable(config?.refundsAvailable));
}
