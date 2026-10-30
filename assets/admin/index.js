import { formToolbarActionRegistry } from 'sulu-admin-bundle/views';
import { blockPreviewTransformerRegistry, fieldRegistry } from 'sulu-admin-bundle/containers';
import ExportToolbarAction from './toolbarActions/ExportToolbarAction';
import TestMailToolbarAction from './toolbarActions/TestMailToolbarAction';
import ConditionBuilder from './fields/ConditionBuilder';
import UuidField from './fields/UuidField';
import MailSubjectField from './fields/MailSubjectField';
import MailTextField from './fields/MailTextField';
import ConditionBlockPreviewTransformer from './blockPreviewTransformers/ConditionBlockPreviewTransformer';

formToolbarActionRegistry.add('yiggle_form_wizard.export', ExportToolbarAction);
formToolbarActionRegistry.add('yiggle_form_wizard.test_mail', TestMailToolbarAction);
fieldRegistry.add('fw_condition', ConditionBuilder);
fieldRegistry.add('fw_uuid', UuidField);
fieldRegistry.add('fw_mail_subject', MailSubjectField);
fieldRegistry.add('fw_mail_text', MailTextField);
blockPreviewTransformerRegistry.add('fw_condition', new ConditionBlockPreviewTransformer(), 2048);
