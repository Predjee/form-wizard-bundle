// Sulu admin entry point: each bounded context registers its own admin parts.
// Shared, context-neutral modules live in ./shared.
import { registerCommerce } from './commerce';
import { registerForm } from './form';
import { registerMail } from './mail';
import { registerProcessing } from './processing';
import { registerSubmission } from './submission';
import { registerWebhook } from './webhook';

registerForm();
registerSubmission();
registerMail();
registerWebhook();
registerProcessing();
registerCommerce();
