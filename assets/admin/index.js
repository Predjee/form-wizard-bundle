import { fieldRegistry, listAdapterRegistry, viewRegistry } from 'sulu-admin-bundle/containers';
import { registerDiscount } from './discount';
import { registerForm } from './form';
import { registerMail } from './notification/mail';
import { registerWebhook } from './notification/webhook';
import { registerOrdering } from './ordering';
import { registerPayment } from './payment';
import { registerProcessing } from './processing';
import EmptyStateTableAdapter from './shared/EmptyStateTableAdapter';
import SectionToggle from './shared/SectionToggle';
import SettingsDocument from './shared/settings/SettingsDocument';
import ViewLinkField from './shared/ViewLinkField';
import { registerSubmission } from './submission';
import { registerTax } from './tax';

// The retired section toggle, kept as a field that draws nothing until 2.0.
fieldRegistry.add('fw_section_toggle', SectionToggle);
// A link to another admin view inside a settings form, for every context.
fieldRegistry.add('fw_view_link', ViewLinkField);
// A settings screen drawn as one document with an index, for every context.
viewRegistry.add('yiggle_hive.settings_document', SettingsDocument);
// Sulu's table with an empty state that says what to add.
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
