import { formToolbarActionRegistry } from 'sulu-admin-bundle/views';
import { initializer } from 'sulu-admin-bundle/services';
import { ckeditorPluginRegistry, fieldRegistry } from 'sulu-admin-bundle/containers';
import MailPreviewToolbarAction from './MailPreviewToolbarAction';
import MailSubjectField from './MailSubjectField';
import MailTextField from './MailTextField';
import MailVariablePlugin from './MailVariablePlugin';
import RecipientsField from './RecipientsField';
import settingsSectionRegistry from '../../shared/settings/settingsSectionRegistry';
import { MAIL_SETTINGS_EXTENSIONS } from './settings/mailSettingsExtensions';
import TestMailToolbarAction from './TestMailToolbarAction';
import { setFieldTypes, setGeneralVariables } from './mailVariables';

export function registerMail() {
  formToolbarActionRegistry.add('yiggle_hive.test_mail', TestMailToolbarAction);
  formToolbarActionRegistry.add('yiggle_hive.mail_preview', MailPreviewToolbarAction);
  fieldRegistry.add('hive_mail_subject', MailSubjectField);
  fieldRegistry.add('hive_mail_text', MailTextField);
  fieldRegistry.add('hive_recipients', RecipientsField);
  ckeditorPluginRegistry.add(MailVariablePlugin);
  Object.entries(MAIL_SETTINGS_EXTENSIONS).forEach(([sectionKey, extension]) => settingsSectionRegistry.add(sectionKey, extension));

  initializer.addUpdateConfigHook('yiggle_hive_notification', (config) => {
    setGeneralVariables(config?.generalMailVariables);
    setFieldTypes(config?.fieldTypes);
  });
}
