import { fieldRegistry, listAdapterRegistry, viewRegistry } from 'sulu-admin-bundle/containers';
import { registerCommerce } from './commerce';
import { registerForm } from './form';
import { registerMail } from './mail';
import { registerProcessing } from './processing';
import EmptyStateTableAdapter from './shared/EmptyStateTableAdapter';
import SectionToggle from './shared/SectionToggle';
import SettingsDocument from './shared/settings/SettingsDocument';
import { registerSubmission } from './submission';
import { registerWebhook } from './webhook';

// Retired toggle of ADR 017, kept as a field that draws nothing until 2.0.
fieldRegistry.add('fw_section_toggle', SectionToggle);
// A settings screen drawn as one document with an index, for every context (ADR 024).
viewRegistry.add('yiggle_hive.settings_document', SettingsDocument);
// Sulu's table with an empty state that says what to add.
listAdapterRegistry.add('hive_table', EmptyStateTableAdapter);

registerForm();
registerSubmission();
registerMail();
registerWebhook();
registerProcessing();
registerCommerce();
