import { fieldRegistry, listAdapterRegistry, viewRegistry } from 'sulu-admin-bundle/containers';
import { registerDiscount } from './discount';
import { registerForm } from './form';
import { registerMail } from './notification/mail';
import { registerWebhook } from './notification/webhook';
import { registerOrdering } from './ordering';
import { registerPayment } from './payment';
import { registerProcessing } from './processing';
import EmptyStateTableAdapter from './shared/EmptyStateTableAdapter';
import SettingsDocument from './shared/settings/SettingsDocument';
import ViewLinkField from './shared/ViewLinkField';
import { registerSubmission } from './submission';
import { registerTax } from './tax';

fieldRegistry.add('hive_view_link', ViewLinkField);
viewRegistry.add('yiggle_hive.settings_document', SettingsDocument);
listAdapterRegistry.add('hive_table', EmptyStateTableAdapter);

registerForm();
registerSubmission();
registerMail();
registerWebhook();
registerProcessing();
registerPayment();
registerDiscount();
registerTax();
registerOrdering();
