import { fieldRegistry, viewRegistry } from 'sulu-admin-bundle/containers';
import { registerCommerce } from './commerce';
import { registerForm } from './form';
import { registerMail } from './mail';
import { registerProcessing } from './processing';
import SectionToggle from './shared/SectionToggle';
import SettingsDocument from './shared/settings/SettingsDocument';
import { registerSubmission } from './submission';
import { registerWebhook } from './webhook';

// Toggle of a collapsed settings section, whatever context the section belongs to (ADR 017).
fieldRegistry.add('fw_section_toggle', SectionToggle);
// A settings screen drawn as one document with an index, for every context (ADR 024).
viewRegistry.add('yiggle_hive.settings_document', SettingsDocument);

registerForm();
registerSubmission();
registerMail();
registerWebhook();
registerProcessing();
registerCommerce();
