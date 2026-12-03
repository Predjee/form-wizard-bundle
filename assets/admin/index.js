// Sulu admin entry point: each bounded context registers its own admin parts.
// Shared, context-neutral modules live in ./shared.
import { fieldRegistry } from 'sulu-admin-bundle/containers';
import { registerCommerce } from './commerce';
import { registerForm } from './form';
import { registerMail } from './mail';
import { registerProcessing } from './processing';
import SectionToggle from './shared/SectionToggle';
import { registerSubmission } from './submission';
import { registerWebhook } from './webhook';

// Toggle of a collapsed settings section, whatever context the section belongs to (ADR 017).
fieldRegistry.add('fw_section_toggle', SectionToggle);

registerForm();
registerSubmission();
registerMail();
registerWebhook();
registerProcessing();
registerCommerce();
