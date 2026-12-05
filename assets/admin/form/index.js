import { blockPreviewTransformerRegistry, fieldRegistry, viewRegistry } from 'sulu-admin-bundle/containers';
import { formToolbarActionRegistry } from 'sulu-admin-bundle/views';
import StepsBuilder from './builder/StepsBuilder';
import ConditionBlockPreviewTransformer from './ConditionBlockPreviewTransformer';
import ConditionBuilder from './ConditionBuilder';
import FormPreviewToolbarAction from './FormPreviewToolbarAction';
import OptionCapacityField from './builder/OptionCapacityField';
import FormOverview from './overview/FormOverview';
import UuidField from './UuidField';

export function registerForm() {
  fieldRegistry.add('fw_condition', ConditionBuilder);
  fieldRegistry.add('fw_uuid', UuidField);
  fieldRegistry.add('fw_option_capacity', OptionCapacityField);
  // Used for the steps field when yiggle_form_wizard.admin.form_editor is "builder".
  fieldRegistry.add('fw_steps_builder', StepsBuilder);
  viewRegistry.add('yiggle_form_wizard.form_overview', FormOverview);
  formToolbarActionRegistry.add('yiggle_form_wizard.form_preview', FormPreviewToolbarAction);
  blockPreviewTransformerRegistry.add('fw_condition', new ConditionBlockPreviewTransformer(), 2048);
}
