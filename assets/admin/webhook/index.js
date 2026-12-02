import { fieldRegistry, viewRegistry } from 'sulu-admin-bundle/containers';
import RedirectView from './RedirectView';
import WebhooksField from './WebhooksField';

export function registerWebhook() {
  fieldRegistry.add('fw_webhooks', WebhooksField);
  viewRegistry.add('yiggle_form_wizard.redirect', RedirectView);
}
