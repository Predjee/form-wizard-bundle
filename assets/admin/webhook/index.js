import { fieldRegistry, viewRegistry } from 'sulu-admin-bundle/containers';
import { initializer } from 'sulu-admin-bundle/services';
import RedirectView from './RedirectView';
import WebhooksField from './WebhooksField';
import { setRefundsAvailable } from './webhookRows';

export function registerWebhook() {
  fieldRegistry.add('fw_webhooks', WebhooksField);
  viewRegistry.add('yiggle_form_wizard.redirect', RedirectView);
  initializer.addUpdateConfigHook('yiggle_form_wizard', (config) => setRefundsAvailable(config?.commerceEnabled));
}
