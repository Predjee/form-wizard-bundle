import { blockPreviewTransformerRegistry, fieldRegistry } from 'sulu-admin-bundle/containers';
import StepsBuilder from './builder/StepsBuilder';
import ConditionBlockPreviewTransformer from './ConditionBlockPreviewTransformer';
import ConditionBuilder from './ConditionBuilder';
import UuidField from './UuidField';

export function registerForm() {
  fieldRegistry.add('fw_condition', ConditionBuilder);
  fieldRegistry.add('fw_uuid', UuidField);
  // Used for the steps field when yiggle_form_wizard.admin.form_editor is "builder".
  fieldRegistry.add('fw_steps_builder', StepsBuilder);
  blockPreviewTransformerRegistry.add('fw_condition', new ConditionBlockPreviewTransformer(), 2048);
}
