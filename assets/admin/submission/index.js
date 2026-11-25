import { formToolbarActionRegistry, listToolbarActionRegistry } from 'sulu-admin-bundle/views';
import ExportToolbarAction from './ExportToolbarAction';
import OpenSubmissionToolbarAction from './OpenSubmissionToolbarAction';
import ResendConfirmationToolbarAction from './ResendConfirmationToolbarAction';

export function registerSubmission() {
  formToolbarActionRegistry.add('yiggle_form_wizard.export', ExportToolbarAction);
  listToolbarActionRegistry.add('yiggle_form_wizard.open_submission', OpenSubmissionToolbarAction);
  listToolbarActionRegistry.add('yiggle_form_wizard.resend_confirmation', ResendConfirmationToolbarAction);
}
