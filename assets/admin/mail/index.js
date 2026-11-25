import { formToolbarActionRegistry } from 'sulu-admin-bundle/views';
import { initializer } from 'sulu-admin-bundle/services';
import { ckeditorPluginRegistry, fieldRegistry } from 'sulu-admin-bundle/containers';
import MailPreviewToolbarAction from './MailPreviewToolbarAction';
import MailSubjectField from './MailSubjectField';
import MailTextField from './MailTextField';
import MailVariablePlugin from './MailVariablePlugin';
import TestMailToolbarAction from './TestMailToolbarAction';
import { setCommerceEnabled } from './mailVariables';

export function registerMail() {
  formToolbarActionRegistry.add('yiggle_form_wizard.test_mail', TestMailToolbarAction);
  formToolbarActionRegistry.add('yiggle_form_wizard.mail_preview', MailPreviewToolbarAction);
  fieldRegistry.add('fw_mail_subject', MailSubjectField);
  fieldRegistry.add('fw_mail_text', MailTextField);
  ckeditorPluginRegistry.add(MailVariablePlugin);

  initializer.addUpdateConfigHook('yiggle_form_wizard', (config) => setCommerceEnabled(config?.commerceEnabled));
}
